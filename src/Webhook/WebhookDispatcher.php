<?php

namespace QuickWP\Webhook;

use QuickWP\Config\SiteConfig;

/**
 * Dispatches lightweight outbound JSON webhooks on QuickWP lifecycle events
 * (e.g., post.published, post.updated, page.published) to external automations
 * such as n8n, Make, Zapier, Slack, Telegram, or custom endpoints.
 */
class WebhookDispatcher
{
    private SiteConfig $config;
    private int $timeout = 5;

    /** @var (callable(string, string, array<int, string>): array<string, mixed>)|null */
    private $sender;

    /**
     * @param (callable(string, string, array<int, string>): array<string, mixed>)|null $sender Optional custom HTTP sender for testing
     */
    public function __construct(SiteConfig $config, ?callable $sender = null)
    {
        $this->config = $config;
        $this->sender = $sender;
    }

    /**
     * Set HTTP timeout in seconds for webhook delivery.
     */
    public function setTimeout(int $seconds): self
    {
        $this->timeout = max(1, $seconds);
        return $this;
    }

    /**
     * Resolve all target URLs configured for a given event (exact match + wildcard '*').
     *
     * @return array<int, string>
     */
    public function getTargetsForEvent(string $event): array
    {
        $hooks = $this->config->getWebhooks();
        $urls = [];

        foreach ([$event, '*'] as $key) {
            if (!isset($hooks[$key])) {
                continue;
            }
            $value = $hooks[$key];
            if (is_string($value) && trim($value) !== '') {
                $urls[] = trim($value);
            } elseif (is_array($value)) {
                foreach ($value as $url) {
                    $trimmedUrl = trim((string) $url);
                    if ($trimmedUrl !== '') {
                        $urls[] = $trimmedUrl;
                    }
                }
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * Dispatch an event payload to all matching configured webhooks.
     *
     * @param array<string, mixed> $data
     * @return array<int, array<string, mixed>> Delivery results per URL
     */
    public function dispatch(string $event, array $data): array
    {
        $urls = $this->getTargetsForEvent($event);
        if (empty($urls)) {
            return [];
        }

        $envelope = [
            'event' => $event,
            'timestamp' => gmdate('c'),
            'data' => $data,
        ];

        $body = json_encode($envelope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            $body = '{}';
        }

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'User-Agent: QuickWP-Webhook/3.0',
            'X-QuickWP-Event: ' . $event,
        ];

        $secret = $this->config->getWebhookSecret();
        if ($secret !== '') {
            $headers[] = 'X-QuickWP-Signature: sha256=' . hash_hmac('sha256', $body, $secret);
        }

        $results = [];
        foreach ($urls as $url) {
            $results[] = $this->send($url, $body, $headers);
        }

        return $results;
    }

    /**
     * Send a single webhook HTTP POST request.
     *
     * @param array<int, string> $headers
     * @return array<string, mixed>
     */
    private function send(string $url, string $body, array $headers): array
    {
        if ($this->sender !== null) {
            return ($this->sender)($url, $body, $headers);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => min(3, $this->timeout),
            CURLOPT_SSL_VERIFYPEER => $this->config->verifySsl(),
            CURLOPT_SSL_VERIFYHOST => $this->config->verifySsl() ? 2 : 0,
        ]);

        $response = curl_exec($ch);
        $errNo = curl_errno($ch);
        $err = $errNo ? curl_error($ch) : null;
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'url' => $url,
            'ok' => !$errNo && $httpCode >= 200 && $httpCode < 300,
            'http_code' => $httpCode,
            'error' => $err,
            'response' => is_string($response) ? $response : '',
        ];
    }
}
