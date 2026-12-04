<?php

namespace QuickWP\Service;

/**
 * Service for checking WordPress REST API connectivity and authentication health.
 */
class HealthService extends AbstractService
{
    /**
     * Run a connectivity and authentication check against the configured WordPress site.
     *
     * @return array<string, mixed>
     */
    public function check(?string $username = null, ?string $appPassword = null): array
    {
        $rootEndpoint = $this->config->getRestRootEndpoint();
        $usersEndpoint = $this->config->getUsersEndpoint();

        if ($rootEndpoint === '' || $usersEndpoint === '') {
            return [
                'ok' => false,
                'reachable' => false,
                'authenticated' => false,
                'latency_ms' => 0,
                'site' => null,
                'user' => null,
                'error' => 'WordPress endpoints not configured.',
            ];
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        $start = microtime(true);

        // 1. Check REST root reachability
        $rootResult = $this->client->get($rootEndpoint, $user, $pass, $this->config->verifySsl());
        $reachable = !empty($rootResult['ok']) && is_array($rootResult['json']);

        $siteInfo = null;
        if ($reachable) {
            $json = $rootResult['json'];
            $siteInfo = [
                'name' => (string) ($json['name'] ?? ''),
                'description' => (string) ($json['description'] ?? ''),
                'url' => (string) ($json['url'] ?? ''),
                'namespaces' => is_array($json['namespaces'] ?? null) ? $json['namespaces'] : [],
            ];
        }

        // 2. Check authenticated user via /users/me?context=edit
        $authenticated = false;
        $userInfo = null;
        $error = null;

        if (!$reachable) {
            $error = $this->formatError($rootResult, 'WordPress REST API is not reachable.');
        } elseif (!$this->hasCredentials($user, $pass)) {
            $error = 'WordPress credentials not configured.';
        } else {
            $meUrl = $this->appendQuery(rtrim($usersEndpoint, '/') . '/me', ['context' => 'edit']);
            $meResult = $this->client->get($meUrl, $user, $pass, $this->config->verifySsl());

            if (!empty($meResult['ok']) && is_array($meResult['json'])) {
                $authenticated = true;
                $me = $meResult['json'];
                $userInfo = [
                    'id' => (int) ($me['id'] ?? 0),
                    'name' => (string) ($me['name'] ?? ''),
                    'slug' => (string) ($me['slug'] ?? ''),
                    'roles' => is_array($me['roles'] ?? null) ? $me['roles'] : [],
                ];
            } else {
                $error = $this->formatError($meResult, 'Authentication failed.');
            }
        }

        $latencyMs = (int) round((microtime(true) - $start) * 1000);

        return [
            'ok' => $reachable && $authenticated,
            'reachable' => $reachable,
            'authenticated' => $authenticated,
            'latency_ms' => $latencyMs,
            'site' => $siteInfo,
            'user' => $userInfo,
            'error' => $error,
        ];
    }

    /**
     * Format an error message from a failed REST response.
     *
     * @param array<string, mixed> $result
     */
    private function formatError(array $result, string $fallback): string
    {
        $parts = [];
        if (!empty($result['http_code']) && (int) $result['http_code'] >= 400) {
            $parts[] = 'HTTP ' . $result['http_code'];
        }
        if (!empty($result['curl_error'])) {
            $parts[] = (string) $result['curl_error'];
        }
        if (is_array($result['json'] ?? null) && !empty($result['json']['message'])) {
            $parts[] = (string) $result['json']['message'];
        }

        return !empty($parts) ? implode(' | ', $parts) : $fallback;
    }
}
