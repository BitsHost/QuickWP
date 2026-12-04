<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Bootstrap;
use QuickWP\Config\SiteConfig;
use QuickWP\Http\RestClientInterface;
use QuickWP\QuickWP;
use QuickWP\Service\CommentService;
use QuickWP\Service\HealthService;
use QuickWP\Service\PostService;
use QuickWP\Service\UserService;

class UserCommentHealthTest extends TestCase
{
    private function createConfig(array $overrides = []): SiteConfig
    {
        return new SiteConfig(array_merge([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'pages_endpoint' => 'https://example.com/wp-json/wp/v2/pages',
            'media_endpoint' => 'https://example.com/wp-json/wp/v2/media',
            'wp_username' => 'admin',
            'wp_app_password' => 'app-pass',
        ], $overrides));
    }

    public function testSiteConfigDerivesUsersCommentsAndRootEndpoints(): void
    {
        $pretty = $this->createConfig();
        $this->assertSame('https://example.com/wp-json/wp/v2/users', $pretty->getUsersEndpoint());
        $this->assertSame('https://example.com/wp-json/wp/v2/comments', $pretty->getCommentsEndpoint());
        $this->assertSame('https://example.com/wp-json', $pretty->getRestRootEndpoint());

        $restRoute = $this->createConfig([
            'posts_endpoint' => 'https://example.com/?rest_route=/wp/v2/posts',
        ]);
        $this->assertSame('https://example.com/?rest_route=/wp/v2/users', $restRoute->getUsersEndpoint());
        $this->assertSame('https://example.com/?rest_route=/wp/v2/comments', $restRoute->getCommentsEndpoint());
        $this->assertSame('https://example.com/?rest_route=/', $restRoute->getRestRootEndpoint());
    }

    public function testUserServiceMeCallsUsersMeWithEditContext(): void
    {
        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->once())
            ->method('get')
            ->with(
                'https://example.com/wp-json/wp/v2/users/me?context=edit',
                'admin',
                'app-pass',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 200, 'json' => ['id' => 1, 'name' => 'Admin']]);

        $service = new UserService($this->createConfig(), $client);
        $res = $service->me();

        $this->assertTrue($res['ok']);
        $this->assertSame('Admin', $res['json']['name']);
    }

    public function testCommentServiceModerationShortcuts(): void
    {
        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->exactly(3))
            ->method('postJson')
            ->willReturn(['ok' => true, 'http_code' => 200, 'json' => ['id' => 77]]);

        $service = new CommentService($this->createConfig(), $client);

        $this->assertTrue($service->approve(77)['ok']);
        $this->assertTrue($service->unapprove(77)['ok']);
        $this->assertTrue($service->spam(77)['ok']);
    }

    public function testHealthServiceReportsConnectedAndAuthenticated(): void
    {
        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->exactly(2))
            ->method('get')
            ->willReturnOnConsecutiveCalls(
                [
                    'ok' => true,
                    'http_code' => 200,
                    'json' => [
                        'name' => 'Demo WP',
                        'description' => 'Just another site',
                        'url' => 'https://example.com',
                        'namespaces' => ['wp/v2'],
                    ],
                ],
                [
                    'ok' => true,
                    'http_code' => 200,
                    'json' => [
                        'id' => 1,
                        'name' => 'Adrian',
                        'slug' => 'adrian',
                        'roles' => ['administrator'],
                    ],
                ]
            );

        $service = new HealthService($this->createConfig(), $client);
        $report = $service->check();

        $this->assertTrue($report['ok']);
        $this->assertTrue($report['reachable']);
        $this->assertTrue($report['authenticated']);
        $this->assertSame('Demo WP', $report['site']['name']);
        $this->assertSame('Adrian', $report['user']['name']);
        $this->assertSame(['administrator'], $report['user']['roles']);
        $this->assertNull($report['error']);
    }

    public function testHealthServiceReportsAuthFailureWhenReachable(): void
    {
        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->exactly(2))
            ->method('get')
            ->willReturnOnConsecutiveCalls(
                ['ok' => true, 'http_code' => 200, 'json' => ['name' => 'Demo WP', 'url' => 'https://example.com']],
                ['ok' => false, 'http_code' => 401, 'json' => ['message' => 'Incorrect password']]
            );

        $service = new HealthService($this->createConfig(), $client);
        $report = $service->check();

        $this->assertFalse($report['ok']);
        $this->assertTrue($report['reachable']);
        $this->assertFalse($report['authenticated']);
        $this->assertSame('HTTP 401 | Incorrect password', $report['error']);
    }

    public function testPostServicePassesThroughAcfFields(): void
    {
        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->once())
            ->method('postJson')
            ->with(
                'https://example.com/wp-json/wp/v2/posts',
                $this->callback(function (array $payload): bool {
                    return ($payload['acf']['seo_score'] ?? null) === 95
                        && ($payload['meta']['custom_key'] ?? null) === 'val';
                }),
                'admin',
                'app-pass',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 50]]);

        $service = new PostService($this->createConfig(), $client);
        $res = $service->create([
            'title' => 'ACF Post',
            'meta' => ['custom_key' => 'val'],
            'acf' => ['seo_score' => 95],
        ]);

        $this->assertTrue($res['ok']);
    }

    public function testQuickWPAndBootstrapExposeNewServices(): void
    {
        $config = $this->createConfig();
        $client = $this->createMock(RestClientInterface::class);
        $qwp = new QuickWP($config, $client);

        $this->assertInstanceOf(UserService::class, $qwp->users());
        $this->assertInstanceOf(CommentService::class, $qwp->comments());
        $this->assertInstanceOf(HealthService::class, $qwp->health());

        $this->assertInstanceOf(UserService::class, Bootstrap::createUserService($config, $client));
        $this->assertInstanceOf(CommentService::class, Bootstrap::createCommentService($config, $client));
        $this->assertInstanceOf(HealthService::class, Bootstrap::createHealthService($config, $client));
    }
}
