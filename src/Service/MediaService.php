<?php

namespace QuickWP\Service;

/**
 * Service for uploading media and managing featured images via WordPress REST API.
 */
class MediaService extends AbstractService
{
    /**
     * Resolve media endpoint (explicit or derived from posts endpoint).
     */
    private function resolveMediaEndpoint(): string
    {
        $endpoint = $this->config->getMediaEndpoint();
        if ($endpoint === '') {
            $endpoint = $this->config->deriveEndpoint($this->config->getPostsEndpoint(), 'media');
        }
        return $endpoint;
    }

    /**
     * Upload a media file from PHP $_FILES array.
     *
     * @param array<string, mixed> $fileInfo PHP $_FILES array item (name, tmp_name, type, etc.)
     * @param array<string, mixed> $data Additional media data (title, alt_text, caption, description, post)
     * @return array<string, mixed> Response with 'ok', 'http_code', 'json', etc.
     */
    public function upload(array $fileInfo, array $data = [], ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->resolveMediaEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Media endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->uploadFile(
            $endpoint,
            $fileInfo,
            $this->buildMediaFields($data),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Upload a local file from disk (programmatic / CLI usage).
     *
     * @param array<string, mixed> $data Additional media data (title, alt_text, caption, description, post)
     * @return array<string, mixed> Response with 'ok', 'http_code', 'json', etc.
     */
    public function uploadFromPath(
        string $filePath,
        array $data = [],
        ?string $username = null,
        ?string $appPassword = null,
        ?string $filename = null,
        ?string $mimeType = null
    ): array {
        $endpoint = $this->resolveMediaEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Media endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->uploadLocalFile(
            $endpoint,
            $filePath,
            $this->buildMediaFields($data),
            $user,
            $pass,
            $this->config->verifySsl(),
            $filename,
            $mimeType
        );
    }

    /**
     * Set featured image for a post.
     *
     * @return array<string, mixed>
     */
    public function setFeaturedImage(int $postId, int $mediaId, ?string $username = null, ?string $appPassword = null): array
    {
        if ($postId <= 0 || $mediaId <= 0) {
            return $this->errorResponse('Invalid post ID or media ID.');
        }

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
            ['featured_media' => $mediaId],
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Get a single media item by ID.
     *
     * @return array<string, mixed>
     */
    public function get(int $mediaId, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->resolveMediaEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Media endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->get(
            $this->appendId($endpoint, $mediaId),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * List media items with optional filters.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function list(array $params = [], ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->resolveMediaEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Media endpoint not configured.');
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
     * Fetch all media items across all pages automatically.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listAll(array $params = [], ?string $username = null, ?string $appPassword = null, int $maxPages = 100): array
    {
        $endpoint = $this->resolveMediaEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Media endpoint not configured.');
        }

        return $this->fetchAllPages($endpoint, $params, $username, $appPassword, $maxPages);
    }

    /**
     * Update media item metadata.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int $mediaId, array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->resolveMediaEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Media endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $this->appendId($endpoint, $mediaId),
            $this->buildMediaFields($data, true),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Delete a media item.
     *
     * @return array<string, mixed>
     */
    public function delete(int $mediaId, bool $force = true, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->resolveMediaEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Media endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->delete(
            $this->appendId($endpoint, $mediaId),
            $user,
            $pass,
            $this->config->verifySsl(),
            $force
        );
    }

    /**
     * Build media fields array from input data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildMediaFields(array $data, bool $isUpdate = false): array
    {
        $fields = [];
        $mediaFields = ['title', 'alt_text', 'caption', 'description'];

        foreach ($mediaFields as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === null) {
                continue;
            }
            if ($data[$field] !== '' || $isUpdate) {
                $fields[$field] = $data[$field];
            }
        }

        if (array_key_exists('post', $data) && $data['post'] !== null) {
            $postId = (int) $data['post'];
            if ($postId > 0 || $isUpdate) {
                $fields['post'] = $postId;
            }
        }

        return $fields;
    }
}
