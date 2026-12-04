<?php

namespace QuickWP\Service;

use QuickWP\Config\SiteConfig;
use QuickWP\Http\RestClientInterface;

/**
 * Base class for QuickWP WordPress REST API services.
 * Consolidates credential resolution, URL building, ID parsing, pagination, and error responses.
 */
abstract class AbstractService
{
    protected SiteConfig $config;
    protected RestClientInterface $client;

    public function __construct(SiteConfig $config, RestClientInterface $client)
    {
        $this->config = $config;
        $this->client = $client;
    }

    /**
     * Resolve effective WordPress credentials (explicit override or site config default).
     *
     * @return array{0: string, 1: string}
     */
    protected function resolveCredentials(?string $username = null, ?string $appPassword = null): array
    {
        return [
            $username ?? $this->config->getUsername(),
            $appPassword ?? $this->config->getAppPassword(),
        ];
    }

    /**
     * Check whether resolved credentials are non-empty.
     */
    protected function hasCredentials(string $user, string $pass): bool
    {
        return $user !== '' && $pass !== '';
    }

    /**
     * Append a numeric resource ID to an endpoint URL.
     */
    protected function appendId(string $endpoint, int $id): string
    {
        return rtrim($endpoint, '/') . '/' . $id;
    }

    /**
     * Append query parameters safely (supports both pretty permalinks and ?rest_route=).
     *
     * @param array<string, mixed> $params
     */
    protected function appendQuery(string $endpoint, array $params): string
    {
        if (empty($params)) {
            return $endpoint;
        }

        $separator = strpos($endpoint, '?') === false ? '?' : '&';
        return $endpoint . $separator . http_build_query($params);
    }

    /**
     * Parse comma-separated ID string or array into an array of positive integers.
     *
     * @param mixed $input
     * @return int[]
     */
    protected function parseIdList($input): array
    {
        if (is_array($input)) {
            return array_values(array_filter(array_map('intval', $input), static fn (int $id): bool => $id > 0));
        }

        if (is_string($input)) {
            $ids = [];
            foreach (explode(',', $input) as $id) {
                $intId = (int) trim($id);
                if ($intId > 0) {
                    $ids[] = $intId;
                }
            }
            return $ids;
        }

        return [];
    }

    /**
     * Paginate through all pages of a WordPress REST collection endpoint.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function fetchAllPages(
        string $endpoint,
        array $params = [],
        ?string $username = null,
        ?string $appPassword = null,
        int $maxPages = 100
    ): array {
        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        $page = max(1, (int) ($params['page'] ?? 1));
        if (!isset($params['per_page'])) {
            $params['per_page'] = 100;
        }

        $allItems = [];
        $lastResult = null;
        $fetchedPages = 0;

        while ($fetchedPages < $maxPages) {
            $params['page'] = $page;
            $url = $this->appendQuery($endpoint, $params);
            $result = $this->client->get($url, $user, $pass, $this->config->verifySsl());
            $lastResult = $result;

            if (empty($result['ok'])) {
                return $result;
            }

            $pageItems = is_array($result['json']) ? $result['json'] : [];
            $allItems = array_merge($allItems, $pageItems);
            $fetchedPages++;

            $totalPages = (int) ($result['headers']['x-wp-totalpages'] ?? 1);
            if ($page >= $totalPages || empty($pageItems)) {
                break;
            }

            $page++;
        }

        return [
            'ok' => true,
            'http_code' => $lastResult['http_code'] ?? 200,
            'curl_error' => null,
            'raw_body' => $lastResult['raw_body'] ?? null,
            'info' => $lastResult['info'] ?? null,
            'json' => $allItems,
            'headers' => $lastResult['headers'] ?? [],
        ];
    }

    /**
     * Build a standardized error response.
     *
     * @return array<string, mixed>
     */
    protected function errorResponse(string $message): array
    {
        return [
            'ok' => false,
            'http_code' => 0,
            'curl_error' => $message,
            'raw_body' => null,
            'info' => null,
            'json' => null,
            'headers' => [],
        ];
    }
}
