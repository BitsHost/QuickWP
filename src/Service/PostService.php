<?php

namespace QuickWP\Service;

/**
 * Service for creating and managing WordPress posts via REST API.
 */
class PostService extends AbstractService
{
    /**
     * Create a new post.
     *
     * @param array<string, mixed> $data Post data (title, content, status, excerpt, slug, categories, tags, template, etc.)
     * @param string|null $username Override username (optional)
     * @param string|null $appPassword Override app password (optional)
     * @return array<string, mixed> Response with 'ok', 'http_code', 'json', etc.
     */
    public function create(array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPostsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Posts endpoint not configured.');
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
     * Update an existing post.
     *
     * @param int $postId Post ID
     * @param array<string, mixed> $data Fields to update
     * @param string|null $username Override username (optional)
     * @param string|null $appPassword Override app password (optional)
     * @return array<string, mixed> Response
     */
    public function update(int $postId, array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPostsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Posts endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $this->appendId($endpoint, $postId),
            $this->buildPayload($data, true),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Get a single post by ID.
     *
     * @return array<string, mixed>
     */
    public function get(int $postId, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPostsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Posts endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->get(
            $this->appendId($endpoint, $postId),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * List posts with optional filters.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function list(array $params = [], ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPostsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Posts endpoint not configured.');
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
     * Fetch all posts across all pages automatically.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listAll(array $params = [], ?string $username = null, ?string $appPassword = null, int $maxPages = 100): array
    {
        $endpoint = $this->config->getPostsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Posts endpoint not configured.');
        }

        return $this->fetchAllPages($endpoint, $params, $username, $appPassword, $maxPages);
    }

    /**
     * Delete a post.
     *
     * @return array<string, mixed>
     */
    public function delete(int $postId, bool $force = false, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPostsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Posts endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->delete(
            $this->appendId($endpoint, $postId),
            $user,
            $pass,
            $this->config->verifySsl(),
            $force
        );
    }

    /**
     * Build post payload from input data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildPayload(array $data, bool $isUpdate = false): array
    {
        $payload = [];

        $fields = ['title', 'content', 'excerpt', 'status', 'slug', 'date', 'author', 'featured_media', 'comment_status', 'ping_status', 'format', 'sticky', 'template'];
        $clearableFields = ['excerpt', 'template', 'featured_media', 'sticky'];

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

        if (!empty($data['meta']) && is_array($data['meta'])) {
            $payload['meta'] = $data['meta'];
        }
        if (!empty($data['acf']) && is_array($data['acf'])) {
            $payload['acf'] = $data['acf'];
        }

        return $payload;
    }
}
