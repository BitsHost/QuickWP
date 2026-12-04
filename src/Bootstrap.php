<?php

namespace QuickWP;

use QuickWP\Config\Config;
use QuickWP\Config\ConfigLoader;
use QuickWP\Config\SiteConfig;
use QuickWP\Http\AccessControl;
use QuickWP\Http\RestClient;
use QuickWP\Http\RestClientInterface;
use QuickWP\Service\PostService;
use QuickWP\Service\PageService;
use QuickWP\Service\CptService;
use QuickWP\Service\MediaService;
use QuickWP\Service\MenuService;
use QuickWP\Service\TaxonomyService;
use QuickWP\Service\TemplateService;
use QuickWP\Service\UserService;
use QuickWP\Service\CommentService;
use QuickWP\Service\HealthService;

/**
 * Main factory/bootstrap for wiring QuickWP components.
 * Provides convenient static methods for creating services with proper dependencies.
 */
class Bootstrap
{
    private static ?RestClient $restClient = null;
    private static ?ConfigLoader $configLoader = null;

    /**
     * Create a ConfigLoader instance.
     */
    public static function createConfigLoader(string $baseDir): ConfigLoader
    {
        return new ConfigLoader($baseDir);
    }

    /**
     * Get or create the singleton ConfigLoader.
     */
    public static function getConfigLoader(string $baseDir = ''): ConfigLoader
    {
        if (self::$configLoader === null) {
            if ($baseDir === '') {
                $baseDir = dirname(__DIR__);
            }
            self::$configLoader = new ConfigLoader($baseDir);
        }
        return self::$configLoader;
    }

    /**
     * Create a SiteConfig from arrays.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $siteOverrides
     */
    public static function createSiteConfig(array $base, array $siteOverrides = []): SiteConfig
    {
        return new SiteConfig(array_merge($base, $siteOverrides));
    }

    /**
     * Load SiteConfig from config files for a given site key.
     */
    public static function loadSiteConfig(string $siteKey = '', string $baseDir = ''): SiteConfig
    {
        $loader = self::getConfigLoader($baseDir);
        return $loader->createSiteConfig($siteKey);
    }

    /**
     * Get or create the singleton RestClient.
     */
    public static function getRestClient(): RestClient
    {
        if (self::$restClient === null) {
            self::$restClient = new RestClient();
        }
        return self::$restClient;
    }

    /**
     * Create a new RestClient instance.
     */
    public static function createRestClient(): RestClient
    {
        return new RestClient();
    }

    /**
     * Create an AccessControl instance.
     */
    public static function createAccessControl(SiteConfig $config): AccessControl
    {
        return new AccessControl($config);
    }

    /**
     * Create PostService with dependencies.
     */
    public static function createPostService(SiteConfig $config, ?RestClientInterface $client = null): PostService
    {
        return new PostService($config, $client ?? self::getRestClient());
    }

    /**
     * Create PageService with dependencies.
     */
    public static function createPageService(SiteConfig $config, ?RestClientInterface $client = null): PageService
    {
        return new PageService($config, $client ?? self::getRestClient());
    }

    /**
     * Create CptService with dependencies.
     */
    public static function createCptService(SiteConfig $config, ?RestClientInterface $client = null): CptService
    {
        return new CptService($config, $client ?? self::getRestClient());
    }

    /**
     * Create MediaService with dependencies.
     */
    public static function createMediaService(SiteConfig $config, ?RestClientInterface $client = null): MediaService
    {
        return new MediaService($config, $client ?? self::getRestClient());
    }

    /**
     * Create TaxonomyService with dependencies.
     */
    public static function createTaxonomyService(SiteConfig $config, ?RestClientInterface $client = null): TaxonomyService
    {
        return new TaxonomyService($config, $client ?? self::getRestClient());
    }

    /**
     * Create MenuService with dependencies.
     */
    public static function createMenuService(SiteConfig $config, ?RestClientInterface $client = null): MenuService
    {
        return new MenuService($config, $client ?? self::getRestClient());
    }

    /**
     * Create TemplateService with dependencies.
     */
    public static function createTemplateService(SiteConfig $config, ?RestClientInterface $client = null): TemplateService
    {
        return new TemplateService($config, $client ?? self::getRestClient());
    }

    /**
     * Create UserService with dependencies.
     */
    public static function createUserService(SiteConfig $config, ?RestClientInterface $client = null): UserService
    {
        return new UserService($config, $client ?? self::getRestClient());
    }

    /**
     * Create CommentService with dependencies.
     */
    public static function createCommentService(SiteConfig $config, ?RestClientInterface $client = null): CommentService
    {
        return new CommentService($config, $client ?? self::getRestClient());
    }

    /**
     * Create HealthService with dependencies.
     */
    public static function createHealthService(SiteConfig $config, ?RestClientInterface $client = null): HealthService
    {
        return new HealthService($config, $client ?? self::getRestClient());
    }

    /**
     * Initialize and enforce access control.
     */
    public static function enforceAccess(SiteConfig $config): void
    {
        $access = new AccessControl($config);
        $access->enforce();
    }

    /**
     * Quick setup: load config, enforce access, and return config.
     * Useful for the new public controllers.
     */
    public static function init(string $baseDir = ''): SiteConfig
    {
        $loader = self::getConfigLoader($baseDir);
        $siteKey = $loader->resolveSiteKey();
        $config = $loader->createSiteConfig($siteKey);

        self::enforceAccess($config);

        return $config;
    }

    /**
     * Reset singleton instances (useful for testing).
     */
    public static function reset(): void
    {
        self::$restClient = null;
        self::$configLoader = null;
    }
}
