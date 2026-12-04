<?php

namespace QuickWP\Service;

/**
 * Service for fetching available WordPress templates via REST API.
 */
class TemplateService extends AbstractService
{
    /** @var array<string, array<int|string, string>> */
    private static array $cache = [];

    /**
     * Get available page templates from WordPress.
     * Fetches from the REST API schema and merges configured templates.
     *
     * @return array<int|string, string> ['template-file.php' => 'Template Name', ...]
     */
    public function getPageTemplates(): array
    {
        $cacheKey = 'page_templates_' . md5($this->config->getPagesEndpoint());

        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        $templates = $this->fetchTemplatesFromSchema($this->config->getPagesEndpoint());

        $configTemplates = $this->config->getPageTemplates();
        if (!empty($configTemplates)) {
            foreach ($configTemplates as $file => $name) {
                if ($file !== '' && $file !== '__custom__') {
                    $templates[(string) $file] = (string) $name;
                }
            }
        }

        if (!isset($templates[''])) {
            $templates = ['' => '— Default Template —'] + $templates;
        }

        self::$cache[$cacheKey] = $templates;
        return $templates;
    }

    /**
     * Get available post templates from WordPress.
     *
     * @return array<int|string, string> ['template-file.php' => 'Template Name', ...]
     */
    public function getPostTemplates(): array
    {
        $cacheKey = 'post_templates_' . md5($this->config->getPostsEndpoint());

        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        $templates = $this->fetchTemplatesFromSchema($this->config->getPostsEndpoint());

        $configTemplates = $this->config->getPostTemplates();
        if (!empty($configTemplates)) {
            foreach ($configTemplates as $file => $name) {
                if ($file !== '' && $file !== '__custom__') {
                    $templates[(string) $file] = (string) $name;
                }
            }
        }

        if (!isset($templates[''])) {
            $templates = ['' => '— Default Template —'] + $templates;
        }

        self::$cache[$cacheKey] = $templates;
        return $templates;
    }

    /**
     * Fetch templates from the REST API schema (OPTIONS request).
     *
     * @return array<string, string>
     */
    private function fetchTemplatesFromSchema(string $endpoint): array
    {
        $templates = [];

        if ($endpoint === '') {
            return $templates;
        }

        [$user, $pass] = $this->resolveCredentials();

        $result = $this->client->options($endpoint, $user, $pass, $this->config->verifySsl());

        if (empty($result['ok']) || empty($result['json'])) {
            return $templates;
        }

        $schema = $result['json']['schema']['properties']['template'] ?? null;

        if (is_array($schema) && isset($schema['enum']) && is_array($schema['enum'])) {
            foreach ($schema['enum'] as $templateFile) {
                $templateFile = (string) $templateFile;
                if ($templateFile === '') {
                    $templates[''] = '— Default Template —';
                } else {
                    $templates[$templateFile] = $this->formatTemplateName($templateFile);
                }
            }
        }

        return $templates;
    }

    /**
     * Convert template filename to readable name.
     * e.g., "template-full-width.php" -> "Full Width"
     */
    private function formatTemplateName(string $filename): string
    {
        $name = preg_replace('/\.php$/', '', $filename) ?? $filename;
        $name = preg_replace('/^(template|page|single|tpl)-?/', '', $name) ?? $name;
        $name = str_replace(['-', '_'], ' ', $name);
        $name = ucwords(trim($name));

        return $name !== '' ? $name : $filename;
    }

    /**
     * Clear the template cache.
     */
    public function clearCache(): void
    {
        self::$cache = [];
    }
}
