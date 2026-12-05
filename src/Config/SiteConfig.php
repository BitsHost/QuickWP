<?php

namespace QuickWP\Config;

/**
 * Represents a single site's configuration (endpoints, credentials, flags).
 * Provides convenience methods for common endpoint operations.
 */
class SiteConfig extends Config
{
    // Common config keys
    public const KEY_POSTS_ENDPOINT = 'posts_endpoint';
    public const KEY_PAGES_ENDPOINT = 'pages_endpoint';
    public const KEY_MEDIA_ENDPOINT = 'media_endpoint';
    public const KEY_CATEGORIES_ENDPOINT = 'categories_endpoint';
    public const KEY_TAGS_ENDPOINT = 'tags_endpoint';
    public const KEY_USERS_ENDPOINT = 'users_endpoint';
    public const KEY_COMMENTS_ENDPOINT = 'comments_endpoint';
    public const KEY_USERNAME = 'wp_username';
    public const KEY_APP_PASSWORD = 'wp_app_password';
    public const KEY_VERIFY_SSL = 'verify_ssl';
    public const KEY_DEBUG_HTTP = 'debug_http';
    public const KEY_SHOW_AUTH_FORM = 'show_auth_form';
    public const KEY_ACCESS_MODE = 'access_mode';
    public const KEY_ACCESS_BASIC_USER = 'access_basic_user';
    public const KEY_ACCESS_BASIC_PASSWORD = 'access_basic_password';
    public const KEY_ACCESS_TOKEN = 'access_token';
    public const KEY_CPT_DEFAULT_SLUG = 'cpt_default_slug';
    public const KEY_PAGE_TEMPLATES = 'page_templates';
    public const KEY_POST_TEMPLATES = 'post_templates';
    public const KEY_WEBHOOKS = 'webhooks';
    public const KEY_WEBHOOK_SECRET = 'webhook_secret';
    public const KEY_AI_PROVIDER = 'ai_provider';
    public const KEY_AI_API_KEY = 'ai_api_key';
    public const KEY_AI_MODEL = 'ai_model';
    public const KEY_AI_ENDPOINT = 'ai_endpoint';
    public const KEY_LOCALE = 'locale';

    /**
     * Get posts endpoint URL.
     */
    public function getPostsEndpoint(): string
    {
        return $this->get(self::KEY_POSTS_ENDPOINT, '');
    }

    /**
     * Get pages endpoint URL.
     */
    public function getPagesEndpoint(): string
    {
        return $this->get(self::KEY_PAGES_ENDPOINT, '');
    }

    /**
     * Get media endpoint URL.
     */
    public function getMediaEndpoint(): string
    {
        return $this->get(self::KEY_MEDIA_ENDPOINT, '');
    }

    /**
     * Get categories endpoint URL (or derive from posts endpoint).
     */
    public function getCategoriesEndpoint(): string
    {
        $endpoint = $this->get(self::KEY_CATEGORIES_ENDPOINT, '');
        if ($endpoint === '') {
            $endpoint = $this->deriveEndpoint($this->getPostsEndpoint(), 'categories');
        }
        return $endpoint;
    }

    /**
     * Get tags endpoint URL (or derive from posts endpoint).
     */
    public function getTagsEndpoint(): string
    {
        $endpoint = $this->get(self::KEY_TAGS_ENDPOINT, '');
        if ($endpoint === '') {
            $endpoint = $this->deriveEndpoint($this->getPostsEndpoint(), 'tags');
        }
        return $endpoint;
    }

    /**
     * Get users endpoint URL (or derive from posts endpoint).
     */
    public function getUsersEndpoint(): string
    {
        $endpoint = $this->get(self::KEY_USERS_ENDPOINT, '');
        if ($endpoint === '') {
            $endpoint = $this->deriveEndpoint($this->getPostsEndpoint(), 'users');
        }
        return $endpoint;
    }

    /**
     * Get comments endpoint URL (or derive from posts endpoint).
     */
    public function getCommentsEndpoint(): string
    {
        $endpoint = $this->get(self::KEY_COMMENTS_ENDPOINT, '');
        if ($endpoint === '') {
            $endpoint = $this->deriveEndpoint($this->getPostsEndpoint(), 'comments');
        }
        return $endpoint;
    }

    /**
     * Get the WordPress REST API root endpoint (e.g. https://example.com/wp-json).
     */
    public function getRestRootEndpoint(): string
    {
        $postsEndpoint = $this->getPostsEndpoint();
        if ($postsEndpoint === '') {
            return '';
        }

        if (preg_match('~^(.*?/wp-json)(?:/|$|\?)~', $postsEndpoint, $m)) {
            return $m[1];
        }

        if (preg_match('~^(.*?)\?rest_route=/~', $postsEndpoint, $m)) {
            return $m[1] . '?rest_route=/';
        }

        return $this->getBaseEndpoint();
    }

    /**
     * Get WordPress username.
     */
    public function getUsername(): string
    {
        return $this->get(self::KEY_USERNAME, '');
    }

    /**
     * Get WordPress Application Password.
     */
    public function getAppPassword(): string
    {
        return $this->get(self::KEY_APP_PASSWORD, '');
    }

    /**
     * Check if SSL verification is enabled.
     */
    public function verifySsl(): bool
    {
        return (bool) $this->get(self::KEY_VERIFY_SSL, true);
    }

    /**
     * Check if HTTP debug is enabled.
     */
    public function debugHttp(): bool
    {
        return (bool) $this->get(self::KEY_DEBUG_HTTP, false);
    }

    /**
     * Check if auth form should be shown.
     */
    public function showAuthForm(): bool
    {
        return (bool) $this->get(self::KEY_SHOW_AUTH_FORM, true);
    }

    /**
     * Get access mode (none, basic, token).
     */
    public function getAccessMode(): string
    {
        return $this->get(self::KEY_ACCESS_MODE, 'none');
    }

    /**
     * Get default CPT slug.
     */
    public function getDefaultCptSlug(): string
    {
        return $this->get(self::KEY_CPT_DEFAULT_SLUG, 'post');
    }

    /**
     * Build CPT endpoint from posts endpoint and CPT slug.
     */
    public function buildCptEndpoint(string $slug, ?string $customEndpoint = null): string
    {
        $slug = trim($slug);
        if ($customEndpoint !== null && $customEndpoint !== '') {
            return $customEndpoint;
        }
        if ($slug === '') {
            return $this->getPostsEndpoint();
        }

        return $this->deriveEndpoint($this->getPostsEndpoint(), $slug);
    }

    /**
     * Derive a taxonomy or CPT endpoint from a base endpoint.
     */
    public function deriveEndpoint(string $baseEndpoint, string $type): string
    {
        if ($baseEndpoint === '') {
            return '';
        }

        // Pretty permalinks: https://example.com/wp-json/wp/v2/posts
        if (preg_match('~^(.*?/wp-json/wp/v2/)([^/?]+)(.*)$~', $baseEndpoint, $m)) {
            return $m[1] . $type . $m[3];
        }

        // rest_route style: https://example.com/?rest_route=/wp/v2/posts
        if (preg_match('~(rest_route=/wp/v2/)([^&]+)~', $baseEndpoint)) {
            return preg_replace('~(rest_route=/wp/v2/)([^&]+)~', '$1' . $type, $baseEndpoint) ?? $baseEndpoint;
        }

        // Fallback: replace trailing "posts" or "pages" with the new type
        foreach (['posts', 'pages', 'media'] as $suffix) {
            if (substr($baseEndpoint, -strlen($suffix)) === $suffix) {
                return substr($baseEndpoint, 0, -strlen($suffix)) . $type;
            }
        }

        return $baseEndpoint;
    }

    /**
     * Get base REST API endpoint (without specific resource type).
     * Returns: https://example.com/wp-json/wp/v2
     */
    public function getBaseEndpoint(): string
    {
        $postsEndpoint = $this->getPostsEndpoint();
        if ($postsEndpoint === '') {
            return '';
        }

        // Pretty permalinks: extract base from /wp-json/wp/v2/posts
        if (preg_match('~^(.*?/wp-json/wp/v2)/[^/?]+~', $postsEndpoint, $m)) {
            return $m[1];
        }

        // rest_route style: https://example.com/?rest_route=/wp/v2/posts
        if (preg_match('~^(.*?)\?rest_route=/wp/v2/~', $postsEndpoint, $m)) {
            return $m[1] . '?rest_route=/wp/v2';
        }

        // Fallback: remove trailing resource type
        foreach (['posts', 'pages', 'media'] as $suffix) {
            if (substr($postsEndpoint, -strlen($suffix)) === $suffix) {
                return substr($postsEndpoint, 0, -strlen($suffix) - 1); // -1 for trailing slash
            }
        }

        return $postsEndpoint;
    }

    /**
     * Check if credentials are configured.
     */
    public function hasCredentials(): bool
    {
        return $this->getUsername() !== '' && $this->getAppPassword() !== '';
    }

    /**
     * Get page templates configuration.
     *
     * @return array<string, string>
     */
    public function getPageTemplates(): array
    {
        return $this->get(self::KEY_PAGE_TEMPLATES, []);
    }

    /**
     * Get post templates configuration.
     *
     * @return array<string, string>
     */
    public function getPostTemplates(): array
    {
        return $this->get(self::KEY_POST_TEMPLATES, []);
    }

    /**
     * Get outbound webhook map (event => URL or list of URLs).
     *
     * @return array<string, string|array<int, string>>
     */
    public function getWebhooks(): array
    {
        $hooks = $this->get(self::KEY_WEBHOOKS, []);
        return is_array($hooks) ? $hooks : [];
    }

    /**
     * Get optional HMAC secret for signing outbound webhooks.
     */
    public function getWebhookSecret(): string
    {
        return (string) $this->get(self::KEY_WEBHOOK_SECRET, '');
    }

    /**
     * Get configured AI provider ('gemini', 'openai', 'ollama', or '' if disabled).
     */
    public function getAiProvider(): string
    {
        return strtolower(trim((string) $this->get(self::KEY_AI_PROVIDER, '')));
    }

    /**
     * Get AI provider API key (not required for local Ollama).
     */
    public function getAiApiKey(): string
    {
        return trim((string) $this->get(self::KEY_AI_API_KEY, ''));
    }

    /**
     * Get AI model name (or sensible default per provider).
     */
    public function getAiModel(): string
    {
        $model = trim((string) $this->get(self::KEY_AI_MODEL, ''));
        if ($model !== '') {
            return $model;
        }

        return match ($this->getAiProvider()) {
            'gemini' => 'gemini-3.5-flash-lite',
            'openai' => 'gpt-4o-mini',
            'ollama' => 'llama3.2',
            default => '',
        };
    }

    /**
     * Get optional custom AI API base endpoint (e.g., http://localhost:11434 for Ollama).
     */
    public function getAiEndpoint(): string
    {
        return rtrim(trim((string) $this->get(self::KEY_AI_ENDPOINT, '')), '/');
    }

    /**
     * Check whether AI Concierge is ready to run.
     */
    public function isAiConfigured(): bool
    {
        $provider = $this->getAiProvider();
        if ($provider === '') {
            return false;
        }
        if ($provider === 'ollama') {
            return true;
        }
        return in_array($provider, ['gemini', 'openai'], true) && $this->getAiApiKey() !== '';
    }

    /**
     * Get default UI locale (e.g. 'en', 'ro').
     */
    public function getLocale(): string
    {
        return (string) $this->get(self::KEY_LOCALE, 'en');
    }
}
