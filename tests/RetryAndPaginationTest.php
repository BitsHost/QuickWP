<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Config\SiteConfig;
use QuickWP\Http\RestClient;
use QuickWP\Http\RestClientInterface;
use QuickWP\Service\PostService;
use QuickWP\Service\TaxonomyService;

class RetryAndPaginationTest extends TestCase
{
    public function testIsRetryableResponseIdentifiesTransientFailures(): void
    {
        $client = new RestClient();

        $this->assertTrue($client->isRetryableResponse(['ok' => false, 'http_code' => 429]));
        $this->assertTrue($client->isRetryableResponse(['ok' => false, 'http_code' => 502]));
        $this->assertTrue($client->isRetryableResponse(['ok' => false, 'http_code' => 503]));
        $this->assertTrue($client->isRetryableResponse(['ok' => false, 'http_code' => 504]));
        $this->assertTrue($client->isRetryableResponse(['ok' => false, 'http_code' => 0, 'curl_error' => 'Timed out']));

        $this->assertFalse($client->isRetryableResponse(['ok' => true, 'http_code' => 200]));
        $this->assertFalse($client->isRetryableResponse(['ok' => false, 'http_code' => 400]));
        $this->assertFalse($client->isRetryableResponse(['ok' => false, 'http_code' => 401]));
        $this->assertFalse($client->isRetryableResponse(['ok' => false, 'http_code' => 404]));
    }

    public function testExecuteWithRetryRetriesUntilSuccess(): void
    {
        $client = new class extends RestClient {
            public function runRetryable(callable $fn): array
            {
                return $this->executeWithRetry($fn);
            }
        };
        $client->setMaxRetries(2, 0);

        $calls = 0;
        $result = $client->runRetryable(function () use (&$calls): array {
            $calls++;
            if ($calls < 3) {
                return ['ok' => false, 'http_code' => 503, 'headers' => []];
            }
            return ['ok' => true, 'http_code' => 200, 'json' => ['status' => 'recovered'], 'headers' => []];
        });

        $this->assertSame(3, $calls);
        $this->assertTrue($result['ok']);
        $this->assertSame('recovered', $result['json']['status']);
    }

    public function testExecuteWithRetryDoesNotRetryNonTransientErrors(): void
    {
        $client = new class extends RestClient {
            public function runRetryable(callable $fn): array
            {
                return $this->executeWithRetry($fn);
            }
        };
        $client->setMaxRetries(3, 0);

        $calls = 0;
        $result = $client->runRetryable(function () use (&$calls): array {
            $calls++;
            return ['ok' => false, 'http_code' => 401, 'headers' => []];
        });

        $this->assertSame(1, $calls);
        $this->assertFalse($result['ok']);
    }

    public function testPostServiceListAllAggregatesMultiplePages(): void
    {
        $config = new SiteConfig([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'wp_username' => 'admin',
            'wp_app_password' => 'pass',
        ]);

        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->exactly(2))
            ->method('get')
            ->willReturnOnConsecutiveCalls(
                [
                    'ok' => true,
                    'http_code' => 200,
                    'json' => [['id' => 1], ['id' => 2]],
                    'headers' => ['x-wp-totalpages' => '2'],
                ],
                [
                    'ok' => true,
                    'http_code' => 200,
                    'json' => [['id' => 3]],
                    'headers' => ['x-wp-totalpages' => '2'],
                ]
            );

        $service = new PostService($config, $client);
        $result = $service->listAll(['status' => 'publish']);

        $this->assertTrue($result['ok']);
        $this->assertCount(3, $result['json']);
        $this->assertSame([1, 2, 3], array_column($result['json'], 'id'));
    }

    public function testTaxonomyServiceListAllStopsAndReturnsErrorOnFailure(): void
    {
        $config = new SiteConfig([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'wp_username' => 'admin',
            'wp_app_password' => 'pass',
        ]);

        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->once())
            ->method('get')
            ->willReturn([
                'ok' => false,
                'http_code' => 403,
                'json' => ['message' => 'Forbidden'],
                'headers' => [],
            ]);

        $service = new TaxonomyService($config, $client);
        $result = $service->listAll('categories');

        $this->assertFalse($result['ok']);
        $this->assertSame(403, $result['http_code']);
    }
}
