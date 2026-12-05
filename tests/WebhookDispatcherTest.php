<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Config\SiteConfig;
use QuickWP\Webhook\WebhookDispatcher;

class WebhookDispatcherTest extends TestCase
{
    public function testNoWebhooksConfiguredReturnsEmpty(): void
    {
        $config = new SiteConfig([]);
        $dispatcher = new WebhookDispatcher($config);

        $this->assertSame([], $dispatcher->dispatch('post.published', ['id' => 1]));
    }

    public function testResolvesExactAndWildcardTargetsWithDeduplication(): void
    {
        $config = new SiteConfig([
            'webhooks' => [
                'post.published' => ['https://hooks.test/a', 'https://hooks.test/shared'],
                '*' => 'https://hooks.test/shared',
            ],
        ]);
        $dispatcher = new WebhookDispatcher($config);

        $targets = $dispatcher->getTargetsForEvent('post.published');
        $this->assertSame(['https://hooks.test/a', 'https://hooks.test/shared'], $targets);
    }

    public function testDispatchSignsPayloadWithHmacWhenSecretConfigured(): void
    {
        $captured = [];
        $sender = static function (string $url, string $body, array $headers) use (&$captured): array {
            $captured[] = ['url' => $url, 'body' => $body, 'headers' => $headers];
            return ['url' => $url, 'ok' => true, 'http_code' => 200, 'error' => null, 'response' => 'ok'];
        };

        $config = new SiteConfig([
            'webhooks' => ['post.published' => 'https://n8n.test/hook'],
            'webhook_secret' => 'top-secret',
        ]);

        $dispatcher = new WebhookDispatcher($config, $sender);
        $results = $dispatcher->dispatch('post.published', ['id' => 42, 'title' => 'Hello']);

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]['ok']);
        $this->assertCount(1, $captured);
        $this->assertSame('https://n8n.test/hook', $captured[0]['url']);

        $expectedSig = 'X-QuickWP-Signature: sha256=' . hash_hmac('sha256', $captured[0]['body'], 'top-secret');
        $this->assertContains('X-QuickWP-Event: post.published', $captured[0]['headers']);
        $this->assertContains($expectedSig, $captured[0]['headers']);

        $decoded = json_decode($captured[0]['body'], true);
        $this->assertSame('post.published', $decoded['event']);
        $this->assertSame(42, $decoded['data']['id']);
    }
}
