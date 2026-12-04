<?php

namespace QuickWP\Service;

/**
 * Service for querying WordPress users via REST API.
 */
class UserService extends AbstractService
{
    /**
     * Get the currently authenticated user (/users/me?context=edit).
     *
     * @return array<string, mixed>
     */
    public function me(?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getUsersEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Users endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        $url = $this->appendQuery(rtrim($endpoint, '/') . '/me', ['context' => 'edit']);

        return $this->client->get($url, $user, $pass, $this->config->verifySsl());
    }

    /**
     * Get a single user by ID.
     *
     * @return array<string, mixed>
     */
    public function get(int $userId, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getUsersEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Users endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->get(
            $this->appendId($endpoint, $userId),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * List users with optional filters.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function list(array $params = [], ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getUsersEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Users endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->get(
            $this->appendQuery($endpoint, $params),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Fetch all users across all pages automatically.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listAll(array $params = [], ?string $username = null, ?string $appPassword = null, int $maxPages = 100): array
    {
        $endpoint = $this->config->getUsersEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Users endpoint not configured.');
        }

        return $this->fetchAllPages($endpoint, $params, $username, $appPassword, $maxPages);
    }
}
