<?php

namespace QuickWP\Service;

/**
 * Service for creating and managing WordPress Custom Post Type items via REST API.
 */
class CptService extends AbstractService
{
    /**
     * Create a new CPT item.
     *
     * @param string $slug CPT slug (e.g., 'product', 'portfolio', 'event')
     * @param array<string, mixed> $data CPT data (title, content, status, etc.)
     * @param string|null $customEndpoint Override endpoint URL (optional)
     * @param string|null $username Override username (optional)
     * @param string|null $appPassword Override app password (optional)
     * @return array<string, mixed> Response with 'ok', 'http_code', 'json', etc.
     */
    public function create(string $slug, array $data, ?string $customEndpoint = null, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->buildCptEndpoint($slug, $customEndpoint);
        if ($endpoint === '') {
            return $this->errorResponse('CPT endpoint could not be determined. Configure posts_endpoint or provide a custom endpoint.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $endpoint,
            $this->buildPayload($data),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Update an existing CPT item.
     *
     * @param array<string, mixed> $data Fields to update
     * @return array<string, mixed> Response
     */
    public function update(string $slug, int $itemId, array $data, ?string $customEndpoint = null, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->buildCptEndpoint($slug, $customEndpoint);
        if ($endpoint === '') {
            return $this->errorResponse('CPT endpoint could not be determined.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $this->appendId($endpoint, $itemId),
            $this->buildPayload($data, true),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Get a single CPT item by ID.
     *
     * @return array<string, mixed>
     */
    public function get(string $slug, int $itemId, ?string $customEndpoint = null, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->buildCptEndpoint($slug, $customEndpoint);
        if ($endpoint === '') {
            return $this->errorResponse('CPT endpoint could not be determined.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->get(
            $this->appendId($endpoint, $itemId),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * List CPT items with optional filters.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function list(string $slug, array $params = [], ?string $customEndpoint = null, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->buildCptEndpoint($slug, $customEndpoint);
        if ($endpoint === '') {
            return $this->errorResponse('CPT endpoint could not be determined.');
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
     * Fetch all CPT items across all pages automatically.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listAll(string $slug, array $params = [], ?string $customEndpoint = null, ?string $username = null, ?string $appPassword = null, int $maxPages = 100): array
    {
        $endpoint = $this->config->buildCptEndpoint($slug, $customEndpoint);
        if ($endpoint === '') {
            return $this->errorResponse('CPT endpoint could not be determined.');
        }

        return $this->fetchAllPages($endpoint, $params, $username, $appPassword, $maxPages);
    }

    /**
     * Delete a CPT item.
     *
     * @return array<string, mixed>
     */
    public function delete(string $slug, int $itemId, bool $force = false, ?string $customEndpoint = null, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->buildCptEndpoint($slug, $customEndpoint);
        if ($endpoint === '') {
            return $this->errorResponse('CPT endpoint could not be determined.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->delete(
            $this->appendId($endpoint, $itemId),
            $user,
            $pass,
            $this->config->verifySsl(),
            $force
        );
    }

    /**
     * Build CPT payload from input data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildPayload(array $data, bool $isUpdate = false): array
    {
        $payload = [];

        $fields = ['title', 'content', 'excerpt', 'status', 'slug', 'date', 'author', 'featured_media', 'comment_status', 'ping_status', 'template'];
        $clearableFields = ['excerpt', 'template', 'featured_media'];

        foreach ($fields as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === null) {
                continue;
            }

            if ($data[$field] !== '' || ($isUpdate && in_array($field, $clearableFields, true))) {
                $payload[$field] = $data[$field];
            }
        }

        if (array_key_exists('categories', $data) && $data['categories'] !== null) {
            if (!empty($data['categories']) || $isUpdate) {
                $payload['categories'] = $this->parseIdList($data['categories']);
            }
        }
        if (array_key_exists('tags', $data) && $data['tags'] !== null) {
            if (!empty($data['tags']) || $isUpdate) {
                $payload['tags'] = $this->parseIdList($data['tags']);
            }
        }

        foreach ($data as $key => $value) {
            if (!isset($payload[$key]) && is_array($value) && !empty($value)) {
                $payload[$key] = $value;
            }
        }

        if (!empty($data['meta']) && is_array($data['meta'])) {
            $payload['meta'] = $data['meta'];
        }
        if (!empty($data['acf']) && is_array($data['acf'])) {
            $payload['acf'] = $data['acf'];
        }

        return $payload;
    }
}
