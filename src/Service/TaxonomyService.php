<?php

namespace QuickWP\Service;

/**
 * Service for managing WordPress taxonomies (categories, tags, custom) via REST API.
 */
class TaxonomyService extends AbstractService
{
    /**
     * Create a new category.
     *
     * @param array<string, mixed> $data Category data (name, slug, description, parent)
     * @return array<string, mixed> Response
     */
    public function createCategory(array $data, ?string $username = null, ?string $appPassword = null): array
    {
        return $this->create('categories', $data, $username, $appPassword);
    }

    /**
     * Create a new tag.
     *
     * @param array<string, mixed> $data Tag data (name, slug, description)
     * @return array<string, mixed> Response
     */
    public function createTag(array $data, ?string $username = null, ?string $appPassword = null): array
    {
        return $this->create('tags', $data, $username, $appPassword);
    }

    /**
     * Create a term in any taxonomy.
     *
     * @param string $taxonomy Taxonomy slug (categories, tags, or custom)
     * @param array<string, mixed> $data Term data
     * @return array<string, mixed> Response
     */
    public function create(string $taxonomy, array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->getEndpoint($taxonomy);
        if ($endpoint === '') {
            return $this->errorResponse("Endpoint for taxonomy '{$taxonomy}' could not be determined.");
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
     * Update a term in any taxonomy.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(string $taxonomy, int $termId, array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->getEndpoint($taxonomy);
        if ($endpoint === '') {
            return $this->errorResponse("Endpoint for taxonomy '{$taxonomy}' could not be determined.");
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $this->appendId($endpoint, $termId),
            $this->buildPayload($data),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Get a single term by ID.
     *
     * @return array<string, mixed>
     */
    public function get(string $taxonomy, int $termId, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->getEndpoint($taxonomy);
        if ($endpoint === '') {
            return $this->errorResponse("Endpoint for taxonomy '{$taxonomy}' could not be determined.");
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->get(
            $this->appendId($endpoint, $termId),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * List terms in a taxonomy.
     *
     * @param array<string, mixed> $params Query parameters (per_page, page, search, orderby, order, hide_empty, etc.)
     * @return array<string, mixed> Response
     */
    public function list(string $taxonomy, array $params = [], ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->getEndpoint($taxonomy);
        if ($endpoint === '') {
            return $this->errorResponse("Endpoint for taxonomy '{$taxonomy}' could not be determined.");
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
     * Fetch all terms in a taxonomy across all pages automatically.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listAll(string $taxonomy, array $params = [], ?string $username = null, ?string $appPassword = null, int $maxPages = 100): array
    {
        $endpoint = $this->getEndpoint($taxonomy);
        if ($endpoint === '') {
            return $this->errorResponse("Endpoint for taxonomy '{$taxonomy}' could not be determined.");
        }

        return $this->fetchAllPages($endpoint, $params, $username, $appPassword, $maxPages);
    }

    /**
     * List categories.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listCategories(array $params = [], ?string $username = null, ?string $appPassword = null): array
    {
        return $this->list('categories', $params, $username, $appPassword);
    }

    /**
     * List tags.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listTags(array $params = [], ?string $username = null, ?string $appPassword = null): array
    {
        return $this->list('tags', $params, $username, $appPassword);
    }

    /**
     * Delete a term.
     *
     * @return array<string, mixed>
     */
    public function delete(string $taxonomy, int $termId, bool $force = false, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->getEndpoint($taxonomy);
        if ($endpoint === '') {
            return $this->errorResponse("Endpoint for taxonomy '{$taxonomy}' could not be determined.");
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->delete(
            $this->appendId($endpoint, $termId),
            $user,
            $pass,
            $this->config->verifySsl(),
            $force
        );
    }

    /**
     * Get endpoint for a taxonomy.
     */
    private function getEndpoint(string $taxonomy): string
    {
        if ($taxonomy === 'categories') {
            $endpoint = $this->config->getCategoriesEndpoint();
            if ($endpoint !== '') {
                return $endpoint;
            }
        }

        if ($taxonomy === 'tags') {
            $endpoint = $this->config->getTagsEndpoint();
            if ($endpoint !== '') {
                return $endpoint;
            }
        }

        $postsEndpoint = $this->config->getPostsEndpoint();
        if ($postsEndpoint !== '') {
            return $this->config->deriveEndpoint($postsEndpoint, $taxonomy);
        }

        return '';
    }

    /**
     * Build term payload from input data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildPayload(array $data): array
    {
        $payload = [];
        $fields = ['name', 'slug', 'description', 'parent', 'meta'];

        foreach ($fields as $field) {
            if (isset($data[$field])) {
                $payload[$field] = $field === 'parent' ? (int) $data[$field] : $data[$field];
            }
        }

        return $payload;
    }
}
