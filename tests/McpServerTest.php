<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Http\RestClientInterface;
use QuickWP\Mcp\McpServer;

class McpServerTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/quickwp_mcp_' . uniqid();
        mkdir($this->tmpDir, 0777, true);

        file_put_contents($this->tmpDir . '/quick-config.php', "<?php return ['wp_username' => 'admin', 'wp_app_password' => 'secret-pass'];");
        file_put_contents($this->tmpDir . '/quick-sites.php', "<?php return [
            'default_site' => 'main',
            'sites' => [
                'main' => [
                    'label' => 'Main Site',
                    'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
                    'pages_endpoint' => 'https://example.com/wp-json/wp/v2/pages',
                    'media_endpoint' => 'https://example.com/wp-json/wp/v2/media',
                    'wp_app_password' => 'do-not-leak-me',
                ],
            ],
        ];");
    }

    protected function tearDown(): void
    {
        @unlink($this->tmpDir . '/quick-config.php');
        @unlink($this->tmpDir . '/quick-sites.php');
        @rmdir($this->tmpDir);
    }

    public function testInitializePingAndNotification(): void
    {
        $server = new McpServer($this->tmpDir);

        $init = $server->handleMessage(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize']);
        $this->assertNotNull($init);
        $this->assertSame(McpServer::PROTOCOL_VERSION, $init['result']['protocolVersion']);
        $this->assertSame(McpServer::SERVER_NAME, $init['result']['serverInfo']['name']);

        // Notification returns null
        $notif = $server->handleMessage(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
        $this->assertNull($notif);

        $ping = $server->handleMessage(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'ping']);
        $this->assertNotNull($ping);
        $this->assertSame(2, $ping['id']);
    }

    public function testToolsListExposesAllElevenTools(): void
    {
        $server = new McpServer($this->tmpDir);
        $res = $server->handleMessage(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list']);

        $this->assertNotNull($res);
        $tools = $res['result']['tools'];
        $this->assertCount(11, $tools);

        $names = array_column($tools, 'name');
        $this->assertContains('quickwp_list_sites', $names);
        $this->assertContains('quickwp_health_check', $names);
        $this->assertContains('quickwp_create_post', $names);
        $this->assertContains('quickwp_list_taxonomies', $names);
        $this->assertContains('quickwp_sync_item', $names);
    }

    public function testListSitesNeverLeaksCredentials(): void
    {
        $server = new McpServer($this->tmpDir);
        $res = $server->handleMessage([
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => ['name' => 'quickwp_list_sites', 'arguments' => []],
        ]);

        $this->assertNotNull($res);
        $this->assertFalse($res['result']['isError']);
        $rawText = $res['result']['content'][0]['text'];
        $this->assertStringNotContainsString('do-not-leak-me', $rawText);
        $this->assertStringNotContainsString('secret-pass', $rawText);

        $payload = json_decode($rawText, true);
        $this->assertTrue($payload['ok']);
        $this->assertSame('Main Site', $payload['sites']['main']['label']);
    }

    public function testCreatePostToolConvertsMarkdownAndDefaultsToDraft(): void
    {
        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->once())
            ->method('postJson')
            ->with(
                'https://example.com/wp-json/wp/v2/posts',
                $this->callback(function (array $payload): bool {
                    return ($payload['title'] ?? null) === 'AI Draft'
                        && ($payload['status'] ?? null) === 'draft'
                        && str_contains((string) ($payload['content'] ?? ''), '<strong>concierge</strong>');
                }),
                'admin',
                'do-not-leak-me',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 501, 'link' => 'https://example.com/?p=501']]);

        $server = new McpServer($this->tmpDir, $client);
        $res = $server->handleMessage([
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => [
                'name' => 'quickwp_create_post',
                'arguments' => [
                    'title' => 'AI Draft',
                    'markdown' => 'Hello **concierge**!',
                ],
            ],
        ]);

        $this->assertNotNull($res);
        $this->assertFalse($res['result']['isError']);
        $payload = json_decode($res['result']['content'][0]['text'], true);
        $this->assertTrue($payload['ok']);
        $this->assertSame(501, $payload['id']);
        $this->assertSame('draft', $payload['status']);
    }

    public function testInvalidJsonAndUnknownMethodReturnJsonRpcErrors(): void
    {
        $server = new McpServer($this->tmpDir);

        $parseErr = json_decode((string) $server->handleJsonLine('{bad json'), true);
        $this->assertSame(-32700, $parseErr['error']['code']);

        $notFound = $server->handleMessage(['jsonrpc' => '2.0', 'id' => 9, 'method' => 'unknown/method']);
        $this->assertNotNull($notFound);
        $this->assertSame(-32601, $notFound['error']['code']);
    }

    public function testServeReadsStdioStreamAndWritesResponses(): void
    {
        $in = fopen('php://memory', 'r+');
        $out = fopen('php://memory', 'r+');
        $this->assertIsResource($in);
        $this->assertIsResource($out);

        fwrite($in, "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"ping\"}\n");
        fwrite($in, "{\"jsonrpc\":\"2.0\",\"method\":\"notifications/initialized\"}\n");
        rewind($in);

        $server = new McpServer($this->tmpDir);
        $server->serve($in, $out);

        rewind($out);
        $output = trim((string) stream_get_contents($out));
        fclose($in);
        fclose($out);

        $decoded = json_decode($output, true);
        $this->assertSame(1, $decoded['id']);
        $this->assertArrayHasKey('result', $decoded);
    }
}
