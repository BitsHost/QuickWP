<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Config\SiteConfig;
use QuickWP\Http\RestClient;
use QuickWP\Service\CptService;
use QuickWP\Service\MediaService;
use QuickWP\Service\MenuService;
use QuickWP\Service\PageService;
use QuickWP\Service\PostService;

class ServicePayloadTest extends TestCase
{
    private function createConfig(array $overrides = []): SiteConfig
    {
        return new SiteConfig(array_merge([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'pages_endpoint' => 'https://example.com/wp-json/wp/v2/pages',
            'media_endpoint' => 'https://example.com/wp-json/wp/v2/media',
            'wp_username' => 'admin',
            'wp_app_password' => 'xxxx xxxx',
        ], $overrides));
    }

    public function testPostServiceIncludesTemplateOnCreate(): void
    {
        $client = $this->createMock(RestClient::class);
        $client->expects($this->once())
            ->method('postJson')
            ->with(
                'https://example.com/wp-json/wp/v2/posts',
                $this->callback(function (array $payload): bool {
                    return ($payload['title'] ?? null) === 'Hello'
                        && ($payload['template'] ?? null) === 'single-full-width.php';
                }),
                'admin',
                'xxxx xxxx',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 10]]);

        $service = new PostService($this->createConfig(), $client);
        $result = $service->create([
            'title' => 'Hello',
            'template' => 'single-full-width.php',
        ]);

        $this->assertTrue($result['ok']);
    }

    public function testPostServiceAllowsClearingFieldsOnUpdate(): void
    {
        $client = $this->createMock(RestClient::class);
        $client->expects($this->once())
            ->method('postJson')
            ->with(
                'https://example.com/wp-json/wp/v2/posts/42',
                $this->callback(function (array $payload): bool {
                    return array_key_exists('excerpt', $payload) && $payload['excerpt'] === ''
                        && array_key_exists('template', $payload) && $payload['template'] === ''
                        && array_key_exists('featured_media', $payload) && $payload['featured_media'] === 0
                        && array_key_exists('tags', $payload) && $payload['tags'] === [];
                }),
                'admin',
                'xxxx xxxx',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 200, 'json' => ['id' => 42]]);

        $service = new PostService($this->createConfig(), $client);
        $result = $service->update(42, [
            'excerpt' => '',
            'template' => '',
            'featured_media' => 0,
            'tags' => [],
        ]);

        $this->assertTrue($result['ok']);
    }

    public function testPageServiceAllowsClearingTemplateOnUpdate(): void
    {
        $client = $this->createMock(RestClient::class);
        $client->expects($this->once())
            ->method('postJson')
            ->with(
                'https://example.com/wp-json/wp/v2/pages/7',
                $this->callback(function (array $payload): bool {
                    return array_key_exists('template', $payload) && $payload['template'] === ''
                        && array_key_exists('featured_media', $payload) && $payload['featured_media'] === 0;
                }),
                'admin',
                'xxxx xxxx',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 200, 'json' => ['id' => 7]]);

        $service = new PageService($this->createConfig(), $client);
        $result = $service->update(7, ['template' => '', 'featured_media' => 0]);

        $this->assertTrue($result['ok']);
    }

    public function testCptServiceIncludesTemplate(): void
    {
        $client = $this->createMock(RestClient::class);
        $client->expects($this->once())
            ->method('postJson')
            ->with(
                'https://example.com/wp-json/wp/v2/product',
                $this->callback(function (array $payload): bool {
                    return ($payload['template'] ?? null) === 'product-wide.php';
                }),
                'admin',
                'xxxx xxxx',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 99]]);

        $service = new CptService($this->createConfig(), $client);
        $result = $service->create('product', ['title' => 'Item', 'template' => 'product-wide.php']);

        $this->assertTrue($result['ok']);
    }

    public function testMenuServiceSupportsRestRouteQueryUrls(): void
    {
        $config = $this->createConfig([
            'posts_endpoint' => 'https://example.com/?rest_route=/wp/v2/posts',
        ]);

        $client = $this->createMock(RestClient::class);
        $client->expects($this->once())
            ->method('get')
            ->with(
                'https://example.com/?rest_route=/wp/v2/menu-items&menus=5&per_page=100',
                'admin',
                'xxxx xxxx',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 200, 'json' => []]);

        $service = new MenuService($config, $client);
        $result = $service->getMenuItems(5);

        $this->assertTrue($result['ok']);
    }

    public function testMediaServiceUploadFromPathDelegatesToRestClient(): void
    {
        $client = $this->createMock(RestClient::class);
        $client->expects($this->once())
            ->method('uploadLocalFile')
            ->with(
                'https://example.com/wp-json/wp/v2/media',
                '/tmp/sample.png',
                ['title' => 'Sample', 'alt_text' => 'Alt'],
                'admin',
                'xxxx xxxx',
                true,
                'custom.png',
                'image/png'
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 55]]);

        $service = new MediaService($this->createConfig(), $client);
        $result = $service->uploadFromPath(
            '/tmp/sample.png',
            ['title' => 'Sample', 'alt_text' => 'Alt'],
            null,
            null,
            'custom.png',
            'image/png'
        );

        $this->assertTrue($result['ok']);
    }

    public function testRestClientSanitizesUploadFilenames(): void
    {
        $client = new RestClient();
        $reflection = new \ReflectionClass($client);
        $method = $reflection->getMethod('sanitizeFilename');
        $method->setAccessible(true);

        $this->assertSame('photo.jpg', $method->invoke($client, '../../evil/photo.jpg'));
        $this->assertSame('testX-Injected-Header.png', $method->invoke($client, "test\"\r\nX-Injected-Header.png"));
        $this->assertSame('upload', $method->invoke($client, "\"\r\n"));
    }
}
