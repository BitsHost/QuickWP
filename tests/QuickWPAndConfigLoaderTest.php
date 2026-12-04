<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Bootstrap;
use QuickWP\Config\ConfigLoader;
use QuickWP\Config\SiteConfig;
use QuickWP\Http\RestClientInterface;
use QuickWP\QuickWP;
use QuickWP\Service\MenuService;
use QuickWP\Service\TaxonomyService;
use QuickWP\Service\TemplateService;

class QuickWPAndConfigLoaderTest extends TestCase
{
    public function testQuickWPStaticHelpers(): void
    {
        $success = [
            'ok' => true,
            'http_code' => 201,
            'json' => ['id' => 123, 'link' => 'https://example.com/hello'],
        ];

        $this->assertTrue(QuickWP::isSuccess($success));
        $this->assertSame(123, QuickWP::getId($success));
        $this->assertSame('https://example.com/hello', QuickWP::getLink($success));

        $mediaSuccess = [
            'ok' => true,
            'http_code' => 201,
            'json' => ['id' => 456, 'source_url' => 'https://example.com/img.jpg'],
        ];
        $this->assertSame('https://example.com/img.jpg', QuickWP::getLink($mediaSuccess));

        $failure = [
            'ok' => false,
            'http_code' => 401,
            'json' => ['message' => 'Unauthorized'],
        ];
        $this->assertFalse(QuickWP::isSuccess($failure));
        $this->assertSame('HTTP 401 | Unauthorized', QuickWP::getError($failure));
    }

    public function testQuickWPLazyLoadsServicesWithInjectedClient(): void
    {
        $client = $this->createMock(RestClientInterface::class);
        $config = new SiteConfig([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'pages_endpoint' => 'https://example.com/wp-json/wp/v2/pages',
            'media_endpoint' => 'https://example.com/wp-json/wp/v2/media',
            'wp_username' => 'admin',
            'wp_app_password' => 'pass',
        ]);

        $qwp = new QuickWP($config, $client);

        $this->assertSame($client, $qwp->getClient());
        $this->assertSame($qwp->posts(), $qwp->posts());
        $this->assertSame($qwp->pages(), $qwp->pages());
        $this->assertSame($qwp->cpt(), $qwp->cpt());
        $this->assertSame($qwp->media(), $qwp->media());
        $this->assertSame($qwp->taxonomy(), $qwp->taxonomy());
        $this->assertSame($qwp->menus(), $qwp->menus());
        $this->assertSame($qwp->templates(), $qwp->templates());
    }

    public function testBootstrapCreatesMenuAndTemplateServices(): void
    {
        $config = new SiteConfig(['posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts']);
        $client = $this->createMock(RestClientInterface::class);

        $this->assertInstanceOf(MenuService::class, Bootstrap::createMenuService($config, $client));
        $this->assertInstanceOf(TemplateService::class, Bootstrap::createTemplateService($config, $client));
    }

    public function testTaxonomyServiceCrudOperations(): void
    {
        $config = new SiteConfig([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'wp_username' => 'admin',
            'wp_app_password' => 'pass',
        ]);

        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->once())
            ->method('postJson')
            ->with(
                'https://example.com/wp-json/wp/v2/categories',
                ['name' => 'News', 'parent' => 3],
                'admin',
                'pass',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 11]]);

        $client->expects($this->once())
            ->method('delete')
            ->with(
                'https://example.com/wp-json/wp/v2/tags/9',
                'admin',
                'pass',
                true,
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 200, 'json' => ['deleted' => true]]);

        $service = new TaxonomyService($config, $client);

        $created = $service->createCategory(['name' => 'News', 'parent' => '3']);
        $this->assertTrue($created['ok']);

        $deleted = $service->delete('tags', 9, true);
        $this->assertTrue($deleted['ok']);
    }

    public function testConfigLoaderMergesBaseAndSiteConfig(): void
    {
        $tmpDir = sys_get_temp_dir() . '/quickwp_test_' . uniqid();
        mkdir($tmpDir, 0777, true);

        try {
            file_put_contents($tmpDir . '/quick-config.php', "<?php return ['verify_ssl' => true, 'wp_username' => 'base-user'];");
            file_put_contents($tmpDir . '/quick-sites.php', "<?php return ['default_site' => 'prod', 'sites' => ['prod' => ['label' => 'Production', 'posts_endpoint' => 'https://prod.test/wp-json/wp/v2/posts'], 'staging' => ['label' => 'Staging', 'verify_ssl' => false]]];");

            $loader = new ConfigLoader($tmpDir);

            $this->assertSame('prod', $loader->getDefaultSiteKey());
            $this->assertSame('Staging', $loader->getSiteLabel('staging'));

            $staging = $loader->createSiteConfig('staging');
            $this->assertSame('base-user', $staging->getUsername());
            $this->assertFalse($staging->verifySsl());
        } finally {
            @unlink($tmpDir . '/quick-config.php');
            @unlink($tmpDir . '/quick-sites.php');
            @rmdir($tmpDir);
        }
    }
}
