<?php

namespace QuickWP\Http;

/**
 * Minimal REST client abstraction around cURL.
 * Consolidates all HTTP communication for WordPress REST API.
 */
class RestClient implements RestClientInterface
{
    private int $timeout = 30;
    private int $connectTimeout = 10;
    private int $maxRetries = 0;
    private int $baseDelayMs = 200;

    /**
     * Set request timeout.
     */
    public function setTimeout(int $seconds): self
    {
        $this->timeout = $seconds;
        return $this;
    }

    /**
     * Set connection timeout.
     */
    public function setConnectTimeout(int $seconds): self
    {
        $this->connectTimeout = $seconds;
        return $this;
    }

    /**
     * Configure automatic retries with exponential backoff for transient errors (429, 502, 503, 504, network).
     */
    public function setMaxRetries(int $maxRetries, int $baseDelayMs = 200): self
    {
        $this->maxRetries = max(0, $maxRetries);
        $this->baseDelayMs = max(0, $baseDelayMs);
        return $this;
    }

    /**
     * Determine if a response qualifies for an automatic retry.
     *
     * @param array<string, mixed> $response
     */
    public function isRetryableResponse(array $response): bool
    {
        if (!empty($response['ok'])) {
            return false;
        }

        $httpCode = (int) ($response['http_code'] ?? 0);
        if (in_array($httpCode, [429, 502, 503, 504], true)) {
            return true;
        }

        // Transient cURL transport failure (http_code === 0 with curl_error)
        return $httpCode === 0 && !empty($response['curl_error']);
    }

    /**
     * Calculate retry delay in milliseconds (honoring numeric Retry-After header when present).
     *
     * @param array<string, mixed> $response
     */
    protected function calculateRetryDelayMs(int $attempt, array $response): int
    {
        $headers = $response['headers'] ?? [];
        if (is_array($headers) && isset($headers['retry-after']) && is_numeric($headers['retry-after'])) {
            $retryAfterMs = (int) $headers['retry-after'] * 1000;
            return min(max(0, $retryAfterMs), 10000);
        }

        return min($this->baseDelayMs * (1 << $attempt), 10000);
    }

    /**
     * Execute a request callable with configured retries and exponential backoff.
     *
     * @param callable(): array<string, mixed> $requestFn
     * @return array<string, mixed>
     */
    protected function executeWithRetry(callable $requestFn): array
    {
        $attempt = 0;

        while (true) {
            $response = $requestFn();

            if ($attempt >= $this->maxRetries || !$this->isRetryableResponse($response)) {
                return $response;
            }

            $delayMs = $this->calculateRetryDelayMs($attempt, $response);
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }

            $attempt++;
        }
    }

    /**
     * Build Basic Auth header value.
     */
    private function buildAuthHeader(string $username, string $appPassword): string
    {
        return 'Basic ' . base64_encode($username . ':' . $appPassword);
    }

    /**
     * Normalize cURL response into a standard array.
     *
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    private function buildResponse(\CurlHandle $ch, string $responseBody, array $headers = []): array
    {
        $curlErrNo = curl_errno($ch);
        $curlErr = $curlErrNo ? curl_error($ch) : null;
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $info = curl_getinfo($ch);

        curl_close($ch);

        return [
            'ok' => !$curlErrNo && $httpCode >= 200 && $httpCode < 300,
            'http_code' => $httpCode,
            'curl_error' => $curlErr,
            'raw_body' => $responseBody,
            'info' => $info,
            'json' => $responseBody ? json_decode($responseBody, true) : null,
            'headers' => $headers,
        ];
    }

    /**
     * Parse response headers into associative array.
     *
     * @return array<string, string>
     */
    private function parseHeaders(string $headerString): array
    {
        $headers = [];
        foreach (explode("\r\n", $headerString) as $line) {
            if (strpos($line, ':') !== false) {
                [$key, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($key))] = trim($value);
            }
        }
        return $headers;
    }

    /**
     * Perform a GET request.
     */
    public function get(string $url, string $username, string $appPassword, bool $verifySsl = true): array
    {
        return $this->executeWithRetry(function () use ($url, $username, $appPassword, $verifySsl): array {
            $ch = curl_init($url);
            $responseHeaders = '';

            curl_setopt_array($ch, [
                CURLOPT_HTTPGET => true,
                CURLOPT_HTTPHEADER => [
                    'Authorization: ' . $this->buildAuthHeader($username, $appPassword),
                    'Accept: application/json',
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
                CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$responseHeaders) {
                    $responseHeaders .= $header;
                    return strlen($header);
                },
            ]);

            $responseBody = curl_exec($ch);
            $headers = $this->parseHeaders($responseHeaders);

            return $this->buildResponse($ch, (string) $responseBody, $headers);
        });
    }

    /**
     * Perform a POST request with JSON payload.
     */
    public function postJson(string $url, array $payload, string $username, string $appPassword, bool $verifySsl = true): array
    {
        return $this->executeWithRetry(function () use ($url, $payload, $username, $appPassword, $verifySsl): array {
            $ch = curl_init($url);
            $responseHeaders = '';
            $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($jsonPayload === false) {
                $jsonPayload = '{}';
            }

            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json; charset=utf-8',
                    'Authorization: ' . $this->buildAuthHeader($username, $appPassword),
                ],
                CURLOPT_POSTFIELDS => $jsonPayload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
                CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$responseHeaders) {
                    $responseHeaders .= $header;
                    return strlen($header);
                },
            ]);

            $responseBody = curl_exec($ch);
            $headers = $this->parseHeaders($responseHeaders);

            return $this->buildResponse($ch, (string) $responseBody, $headers);
        });
    }

    /**
     * Perform a PUT/PATCH request with JSON payload (used for updates).
     */
    public function putJson(string $url, array $payload, string $username, string $appPassword, bool $verifySsl = true, string $method = 'POST'): array
    {
        return $this->executeWithRetry(function () use ($url, $payload, $username, $appPassword, $verifySsl, $method): array {
            $ch = curl_init($url);
            $responseHeaders = '';
            $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($jsonPayload === false) {
                $jsonPayload = '{}';
            }
            $httpMethod = $method !== '' ? $method : 'POST';

            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $httpMethod,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json; charset=utf-8',
                    'Authorization: ' . $this->buildAuthHeader($username, $appPassword),
                ],
                CURLOPT_POSTFIELDS => $jsonPayload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
                CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$responseHeaders) {
                    $responseHeaders .= $header;
                    return strlen($header);
                },
            ]);

            $responseBody = curl_exec($ch);
            $headers = $this->parseHeaders($responseHeaders);

            return $this->buildResponse($ch, (string) $responseBody, $headers);
        });
    }

    /**
     * Perform an OPTIONS request to get API schema.
     */
    public function options(string $url, string $username, string $appPassword, bool $verifySsl = true): array
    {
        return $this->executeWithRetry(function () use ($url, $username, $appPassword, $verifySsl): array {
            $ch = curl_init($url);
            $responseHeaders = '';

            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => 'OPTIONS',
                CURLOPT_HTTPHEADER => [
                    'Authorization: ' . $this->buildAuthHeader($username, $appPassword),
                    'Accept: application/json',
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
                CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$responseHeaders) {
                    $responseHeaders .= $header;
                    return strlen($header);
                },
            ]);

            $responseBody = curl_exec($ch);
            $headers = $this->parseHeaders($responseHeaders);

            return $this->buildResponse($ch, (string) $responseBody, $headers);
        });
    }

    /**
     * Perform a DELETE request.
     */
    public function delete(string $url, string $username, string $appPassword, bool $verifySsl = true, bool $force = false): array
    {
        return $this->executeWithRetry(function () use ($url, $username, $appPassword, $verifySsl, $force): array {
            $deleteUrl = $force ? $url . (strpos($url, '?') === false ? '?' : '&') . 'force=true' : $url;
            $ch = curl_init($deleteUrl);
            $responseHeaders = '';

            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => 'DELETE',
                CURLOPT_HTTPHEADER => [
                    'Authorization: ' . $this->buildAuthHeader($username, $appPassword),
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
                CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$responseHeaders) {
                    $responseHeaders .= $header;
                    return strlen($header);
                },
            ]);

            $responseBody = curl_exec($ch);
            $headers = $this->parseHeaders($responseHeaders);

            return $this->buildResponse($ch, (string) $responseBody, $headers);
        });
    }

    /**
     * Sanitize filename for use in Content-Disposition header.
     */
    private function sanitizeFilename(string $filename): string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        $filename = preg_replace('/["\\\\\r\n\x00-\x1F\x7F]/', '', $filename) ?? '';
        $filename = trim($filename);

        return $filename !== '' ? $filename : 'upload';
    }

    /**
     * Upload a file (multipart/form-data) from PHP $_FILES array.
     */
    public function uploadFile(
        string $url,
        array $fileInfo,
        array $additionalFields,
        string $username,
        string $appPassword,
        bool $verifySsl = true
    ): array {
        if (empty($fileInfo['tmp_name']) || !is_uploaded_file($fileInfo['tmp_name'])) {
            return [
                'ok' => false,
                'http_code' => 0,
                'curl_error' => 'No valid file uploaded.',
                'raw_body' => null,
                'info' => null,
                'json' => null,
                'headers' => [],
            ];
        }

        $filename = $this->sanitizeFilename((string) ($fileInfo['name'] ?? 'upload'));
        $mime = !empty($fileInfo['type']) ? (string) $fileInfo['type'] : 'application/octet-stream';

        return $this->sendFileUpload($url, (string) $fileInfo['tmp_name'], $filename, $mime, $additionalFields, $username, $appPassword, $verifySsl);
    }

    /**
     * Upload a local file from disk (for programmatic / CLI usage).
     */
    public function uploadLocalFile(
        string $url,
        string $filePath,
        array $additionalFields,
        string $username,
        string $appPassword,
        bool $verifySsl = true,
        ?string $filename = null,
        ?string $mimeType = null
    ): array {
        if ($filePath === '' || !is_file($filePath) || !is_readable($filePath)) {
            return [
                'ok' => false,
                'http_code' => 0,
                'curl_error' => 'Local file not found or not readable.',
                'raw_body' => null,
                'info' => null,
                'json' => null,
                'headers' => [],
            ];
        }

        $safeFilename = $this->sanitizeFilename($filename ?? basename($filePath));
        if ($mimeType === null || $mimeType === '') {
            $detected = function_exists('mime_content_type') ? @mime_content_type($filePath) : false;
            $mimeType = is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';
        }

        return $this->sendFileUpload($url, $filePath, $safeFilename, $mimeType, $additionalFields, $username, $appPassword, $verifySsl);
    }

    /**
     * Internal multipart file upload execution.
     *
     * @param array<string, mixed> $additionalFields
     * @return array<string, mixed>
     */
    private function sendFileUpload(
        string $url,
        string $filePath,
        string $filename,
        string $mime,
        array $additionalFields,
        string $username,
        string $appPassword,
        bool $verifySsl
    ): array {
        $ch = curl_init($url);

        $curlFile = new \CURLFile($filePath, $mime, $filename);

        $postFields = array_merge($additionalFields, [
            'file' => $curlFile,
        ]);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: ' . $this->buildAuthHeader($username, $appPassword),
                'Content-Disposition: attachment; filename="' . $filename . '"',
            ],
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
        ]);

        $responseBody = curl_exec($ch);

        return $this->buildResponse($ch, (string) $responseBody);
    }
}
