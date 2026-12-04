<?php

namespace QuickWP\Service;

/**
 * Service for creating and managing WordPress pages via REST API.
 */
class PageService extends AbstractService
{
    /**
     * Create a new page.
     *
     * @param array<string, mixed> $data Page data (title, content, status, excerpt, slug, parent, menu_order, template, etc.)
     * @param string|null $username Override username (optional)
     * @param string|null $appPassword Override app password (optional)
     * @return array<string, mixed> Response with 'ok', 'http_code', 'json', etc.
     */
    public function create(array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPagesEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Pages endpoint not configured.');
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
     * Update an existing page.
     *
     * @param int $pageId Page ID
     * @param array<string, mixed> $data Fields to update
     * @param string|null $username Override username (optional)
     * @param string|null $appPassword Override app password (optional)
     * @return array<string, mixed> Response
     */
    public function update(int $pageId, array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPagesEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Pages endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $this->appendId($endpoint, $pageId),
            $this->buildPayload($data, true),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Get a single page by ID.
     *
     * @return array<string, mixed>
     */
    public function get(int $pageId, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPagesEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Pages endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->get(
            $this->appendId($endpoint, $pageId),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * List pages with optional filters.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function list(array $params = [], ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPagesEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Pages endpoint not configured.');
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
     * Fetch all pages across all pagination pages automatically.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listAll(array $params = [], ?string $username = null, ?string $appPassword = null, int $maxPages = 100): array
    {
        $endpoint = $this->config->getPagesEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Pages endpoint not configured.');
        }

        return $this->fetchAllPages($endpoint, $params, $username, $appPassword, $maxPages);
    }

    /**
     * Delete a page.
     *
     * @return array<string, mixed>
     */
    public function delete(int $pageId, bool $force = false, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getPagesEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Pages endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->delete(
            $this->appendId($endpoint, $pageId),
            $user,
            $pass,
            $this->config->verifySsl(),
            $force
        );
    }

    /**
     * Build page payload from input data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildPayload(array $data, bool $isUpdate = false): array
    {
        $payload = [];

        $fields = ['title', 'content', 'excerpt', 'status', 'slug', 'date', 'author', 'featured_media', 'comment_status', 'ping_status'];
        $clearableFields = ['excerpt', 'featured_media'];

        foreach ($fields as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === null) {
                continue;
            }

            if ($data[$field] !== '' || ($isUpdate && in_array($field, $clearableFields, true))) {
                $payload[$field] = $data[$field];
            }
        }

        if (isset($data['parent'])) {
            $payload['parent'] = (int) $data['parent'];
        }
        if (isset($data['parent_id'])) {
            $payload['parent'] = (int) $data['parent_id'];
        }
        if (isset($data['menu_order'])) {
            $payload['menu_order'] = (int) $data['menu_order'];
        }
        if (array_key_exists('template', $data) && $data['template'] !== null) {
            if ($data['template'] !== '' || $isUpdate) {
                $payload['template'] = $data['template'];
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
