<?php

namespace QuickWP\Http;

/**
 * Contract for HTTP REST clients used by QuickWP services.
 * Enables mocking in tests and swapping transport implementations.
 */
interface RestClientInterface
{
    public function setTimeout(int $seconds): self;

    public function setConnectTimeout(int $seconds): self;

    public function setMaxRetries(int $maxRetries, int $baseDelayMs = 200): self;

    /**
     * @return array<string, mixed>
     */
    public function get(string $url, string $username, string $appPassword, bool $verifySsl = true): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function postJson(string $url, array $payload, string $username, string $appPassword, bool $verifySsl = true): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function putJson(string $url, array $payload, string $username, string $appPassword, bool $verifySsl = true, string $method = 'POST'): array;

    /**
     * @return array<string, mixed>
     */
    public function options(string $url, string $username, string $appPassword, bool $verifySsl = true): array;

    /**
     * @return array<string, mixed>
     */
    public function delete(string $url, string $username, string $appPassword, bool $verifySsl = true, bool $force = false): array;

    /**
     * @param array<string, mixed> $fileInfo
     * @param array<string, mixed> $additionalFields
     * @return array<string, mixed>
     */
    public function uploadFile(
        string $url,
        array $fileInfo,
        array $additionalFields,
        string $username,
        string $appPassword,
        bool $verifySsl = true
    ): array;

    /**
     * @param array<string, mixed> $additionalFields
     * @return array<string, mixed>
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
    ): array;
}
