<?php

namespace QuickWP\Service;

/**
 * Service for managing WordPress Menus via REST API.
 *
 * Works with the WordPress 5.9+ Menus endpoints or plugins exposing /menus and /menu-items.
 */
class MenuService extends AbstractService
{
    /**
     * Build a REST endpoint URL for menu resources, supporting both
     * pretty permalinks (/wp-json/wp/v2) and ?rest_route=/wp/v2.
     *
     * @param array<string, mixed> $query
     */
    private function buildEndpoint(string $path, array $query = []): string
    {
        $base = $this->config->getBaseEndpoint();
        if ($base === '') {
            return '';
        }

        $url = rtrim($base, '/') . '/' . ltrim($path, '/');

        return $this->appendQuery($url, $query);
    }

    /**
     * Get all registered menus.
     *
     * @return array<string, mixed> Response with menu locations and their IDs
     */
    public function getMenus(): array
    {
        $endpoint = $this->buildEndpoint('/menu-locations');
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();

        return $this->client->get($endpoint, $user, $pass, $this->config->verifySsl());
    }

    /**
     * Get a specific menu by location slug.
     *
     * @return array<string, mixed> Response with menu items
     */
    public function getMenuByLocation(string $location): array
    {
        $endpoint = $this->buildEndpoint('/menu-locations/' . urlencode($location));
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();

        return $this->client->get($endpoint, $user, $pass, $this->config->verifySsl());
    }

    /**
     * Get all menu items for a specific menu ID.
     *
     * @return array<string, mixed> Response with menu items
     */
    public function getMenuItems(int $menuId): array
    {
        $endpoint = $this->buildEndpoint('/menu-items', [
            'menus' => $menuId,
            'per_page' => 100,
        ]);
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();

        return $this->client->get($endpoint, $user, $pass, $this->config->verifySsl());
    }

    /**
     * Create a new menu item.
     *
     * @param array<string, mixed> $data Menu item data
     * @return array<string, mixed> Response
     */
    public function createMenuItem(int $menuId, array $data): array
    {
        $endpoint = $this->buildEndpoint('/menu-items');
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $endpoint,
            $this->buildMenuItemPayload($menuId, $data),
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Update an existing menu item.
     *
     * @param array<string, mixed> $data Fields to update
     * @return array<string, mixed> Response
     */
    public function updateMenuItem(int $itemId, array $data): array
    {
        $endpoint = $this->buildEndpoint('/menu-items/' . $itemId);
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        return $this->client->postJson(
            $endpoint,
            $data,
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Delete a menu item.
     *
     * @return array<string, mixed> Response
     */
    public function deleteMenuItem(int $itemId, bool $force = false): array
    {
        $endpoint = $this->buildEndpoint('/menu-items/' . $itemId);
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();

        return $this->client->delete($endpoint, $user, $pass, $this->config->verifySsl(), $force);
    }

    /**
     * Get all navigation menus (requires WP 5.9+).
     *
     * @return array<string, mixed> Response with all nav menus
     */
    public function getNavMenus(): array
    {
        $endpoint = $this->buildEndpoint('/menus', ['per_page' => 100]);
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();

        return $this->client->get($endpoint, $user, $pass, $this->config->verifySsl());
    }

    /**
     * Get a single navigation menu by ID.
     *
     * @return array<string, mixed> Response
     */
    public function getNavMenu(int $menuId): array
    {
        $endpoint = $this->buildEndpoint('/menus/' . $menuId);
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();

        return $this->client->get($endpoint, $user, $pass, $this->config->verifySsl());
    }

    /**
     * Create a new navigation menu.
     *
     * @return array<string, mixed> Response
     */
    public function createNavMenu(string $name, string $slug = ''): array
    {
        $endpoint = $this->buildEndpoint('/menus');
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();
        if (!$this->hasCredentials($user, $pass)) {
            return $this->errorResponse('WordPress credentials not configured.');
        }

        $payload = ['name' => $name];
        if ($slug !== '') {
            $payload['slug'] = $slug;
        }

        return $this->client->postJson(
            $endpoint,
            $payload,
            $user,
            $pass,
            $this->config->verifySsl()
        );
    }

    /**
     * Delete a navigation menu.
     *
     * @return array<string, mixed> Response
     */
    public function deleteNavMenu(int $menuId, bool $force = true): array
    {
        $endpoint = $this->buildEndpoint('/menus/' . $menuId);
        if ($endpoint === '') {
            return $this->errorResponse('Base endpoint not configured.');
        }

        [$user, $pass] = $this->resolveCredentials();

        return $this->client->delete($endpoint, $user, $pass, $this->config->verifySsl(), $force);
    }

    /**
     * Build menu item payload.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildMenuItemPayload(int $menuId, array $data): array
    {
        $payload = [
            'menus' => $menuId,
            'status' => 'publish',
        ];

        if (!empty($data['title'])) {
            $payload['title'] = $data['title'];
        }
        if (!empty($data['url'])) {
            $payload['url'] = $data['url'];
            $payload['type'] = 'custom';
        }
        if (!empty($data['type'])) {
            $payload['type'] = $data['type'];
        }
        if (!empty($data['object_id'])) {
            $payload['object_id'] = (int) $data['object_id'];
        }
        if (!empty($data['object'])) {
            $payload['object'] = $data['object'];
        }
        if (!empty($data['parent'])) {
            $payload['parent'] = (int) $data['parent'];
        }
        if (isset($data['menu_order'])) {
            $payload['menu_order'] = (int) $data['menu_order'];
        }
        if (!empty($data['target'])) {
            $payload['target'] = $data['target'];
        }
        if (!empty($data['classes'])) {
            $payload['classes'] = is_array($data['classes']) ? $data['classes'] : explode(' ', (string) $data['classes']);
        }
        if (!empty($data['description'])) {
            $payload['description'] = $data['description'];
        }
        if (!empty($data['attr_title'])) {
            $payload['attr_title'] = $data['attr_title'];
        }

        return $payload;
    }
}
