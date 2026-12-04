<?php

namespace QuickWP\Service;

/**
 * Service for listing, creating, and moderating WordPress comments via REST API.
 */
class CommentService extends AbstractService
{
    /**
     * List comments with optional filters (status, post, search, per_page, page, etc.).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function list(array $params = [], ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getCommentsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Comments endpoint not configured.');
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
     * Fetch all comments across all pages automatically.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listAll(array $params = [], ?string $username = null, ?string $appPassword = null, int $maxPages = 100): array
    {
        $endpoint = $this->config->getCommentsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Comments endpoint not configured.');
        }

        return $this->fetchAllPages($endpoint, $params, $username, $appPassword, $maxPages);
    }

    /**
     * Get a single comment by ID.
     *
     * @return array<string, mixed>
     */
    public function get(int $commentId, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getCommentsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Comments endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->get(
            $this->appendId($endpoint, $commentId),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Create a new comment.
     *
     * @param array<string, mixed> $data (post, content, author_name, author_email, author_url, parent, status)
     * @return array<string, mixed>
     */
    public function create(array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getCommentsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Comments endpoint not configured.');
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
     * Update an existing comment (content, status, etc.).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int $commentId, array $data, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getCommentsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Comments endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $this->appendId($endpoint, $commentId),
            $this->buildPayload($data),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Approve a comment.
     *
     * @return array<string, mixed>
     */
    public function approve(int $commentId, ?string $username = null, ?string $appPassword = null): array
    {
        return $this->update($commentId, ['status' => 'approve'], $username, $appPassword);
    }

    /**
     * Hold (unapprove) a comment.
     *
     * @return array<string, mixed>
     */
    public function unapprove(int $commentId, ?string $username = null, ?string $appPassword = null): array
    {
        return $this->update($commentId, ['status' => 'hold'], $username, $appPassword);
    }

    /**
     * Mark a comment as spam.
     *
     * @return array<string, mixed>
     */
    public function spam(int $commentId, ?string $username = null, ?string $appPassword = null): array
    {
        return $this->update($commentId, ['status' => 'spam'], $username, $appPassword);
    }

    /**
     * Delete (trash or permanently remove) a comment.
     *
     * @return array<string, mixed>
     */
    public function delete(int $commentId, bool $force = false, ?string $username = null, ?string $appPassword = null): array
    {
        $endpoint = $this->config->getCommentsEndpoint();
        if ($endpoint === '') {
            return $this->errorResponse('Comments endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials($username, $appPassword);

        return $this->client->delete(
            $this->appendId($endpoint, $commentId),
            $user,
            $pass,
            $this->config->verifySsl(),
            $force
        );
    }

    /**
     * Build comment payload from input data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildPayload(array $data): array
    {
        $payload = [];
        $fields = ['content', 'status', 'author_name', 'author_email', 'author_url', 'date'];

        foreach ($fields as $field) {
            if (isset($data[$field]) && $data[$field] !== '') {
                $payload[$field] = $data[$field];
            }
        }

        if (isset($data['post'])) {
            $payload['post'] = (int) $data['post'];
        }
        if (isset($data['parent'])) {
            $payload['parent'] = (int) $data['parent'];
        }
        if (!empty($data['meta']) && is_array($data['meta'])) {
            $payload['meta'] = $data['meta'];
        }

        return $payload;
    }
}
