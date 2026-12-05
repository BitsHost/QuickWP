<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Cli\Application;
use QuickWP\Config\SiteConfig;
use QuickWP\Http\RestClientInterface;
use QuickWP\QuickWP;
use QuickWP\Service\SyncService;

class SyncAndCliTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/quickwp_cli_' . uniqid();
        mkdir($this->tmpDir, 0777, true);

        file_put_contents($this->tmpDir . '/quick-config.php', "<?php return ['wp_username' => 'admin', 'wp_app_password' => 'pass'];");
        file_put_contents($this->tmpDir . '/quick-sites.php', "<?php return [
            'default_site' => 'staging',
            'sites' => [
                'staging' => [
                    'label' => 'Staging',
                    'posts_endpoint' => 'https://staging.test/wp-json/wp/v2/posts',
                    'pages_endpoint' => 'https://staging.test/wp-json/wp/v2/pages',
                    'media_endpoint' => 'https://staging.test/wp-json/wp/v2/media',
                ],
                'prod' => [
                    'label' => 'Production',
                    'posts_endpoint' => 'https://prod.test/wp-json/wp/v2/posts',
                    'pages_endpoint' => 'https://prod.test/wp-json/wp/v2/pages',
                    'media_endpoint' => 'https://prod.test/wp-json/wp/v2/media',
                ],
            ],
        ];");
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . DIRECTORY_SEPARATOR . $item;
                is_dir($path) ? $this->removeDir($path) : @unlink($path);
            }
        }
        @rmdir($dir);
    }

    public function testSyncServiceCopiesPostFromSourceToTarget(): void
    {
        $sourceClient = $this->createMock(RestClientInterface::class);
        $sourceClient->expects($this->once())
            ->method('get')
            ->with('https://staging.test/wp-json/wp/v2/posts/83', 'admin', 'pass', true)
            ->willReturn([
                'ok' => true,
                'http_code' => 200,
                'json' => [
                    'id' => 83,
                    'title' => ['rendered' => 'Staging Article'],
                    'content' => ['rendered' => '<p>Body</p>'],
                    'excerpt' => ['rendered' => 'Short'],
                    'slug' => 'staging-article',
                ],
            ]);

        $targetClient = $this->createMock(RestClientInterface::class);
        $targetClient->expects($this->once())
            ->method('postJson')
            ->with(
                'https://prod.test/wp-json/wp/v2/posts',
                $this->callback(function (array $payload): bool {
                    return ($payload['title'] ?? null) === 'Staging Article'
                        && ($payload['status'] ?? null) === 'draft'
                        && ($payload['slug'] ?? null) === 'staging-article';
                }),
                'admin',
                'pass',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 201, 'link' => 'https://prod.test/staging-article']]);

        $source = new QuickWP(new SiteConfig([
            'posts_endpoint' => 'https://staging.test/wp-json/wp/v2/posts',
            'wp_username' => 'admin',
            'wp_app_password' => 'pass',
        ]), $sourceClient);

        $target = new QuickWP(new SiteConfig([
            'posts_endpoint' => 'https://prod.test/wp-json/wp/v2/posts',
            'wp_username' => 'admin',
            'wp_app_password' => 'pass',
        ]), $targetClient);

        $sync = new SyncService();
        $res = $sync->syncItem($source, $target, 'post', 83);

        $this->assertTrue($res['ok']);
        $this->assertSame(201, QuickWP::getId($res));
    }

    public function testCliSiteListAndHelp(): void
    {
        $app = new Application($this->tmpDir);

        $help = $app->execute(['quickwp', 'help']);
        $this->assertSame(0, $help['code']);
        $this->assertStringContainsString('QuickWP CLI', $help['output']);

        $list = $app->execute(['quickwp', 'site:list', '--json']);
        $this->assertSame(0, $list['code']);
        $json = json_decode($list['output'], true);
        $this->assertTrue($json['ok']);
        $this->assertSame('staging', $json['default_site']);
        $this->assertArrayHasKey('prod', $json['sites']);
    }

    public function testCliPostCreateFromMarkdownFile(): void
    {
        $mdFile = $this->tmpDir . '/hello.md';
        file_put_contents($mdFile, "---\ntitle: CLI Post\nslug: cli-post\nstatus: draft\n---\n\nHello **world**!");

        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->once())
            ->method('postJson')
            ->with(
                'https://staging.test/wp-json/wp/v2/posts',
                $this->callback(function (array $payload): bool {
                    return ($payload['title'] ?? null) === 'CLI Post'
                        && ($payload['slug'] ?? null) === 'cli-post'
                        && str_contains((string) ($payload['content'] ?? ''), '<strong>world</strong>');
                }),
                'admin',
                'pass',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 305, 'link' => 'https://staging.test/cli-post']]);

        $app = new Application($this->tmpDir, $client);
        $res = $app->execute(['quickwp', 'post:create', '--file=' . $mdFile, '--json']);

        $this->assertSame(0, $res['code']);
        $data = json_decode($res['output'], true);
        $this->assertTrue($data['ok']);
        $this->assertSame(305, $data['id']);
    }

    public function testCliExportWritesJsonAndMarkdownFiles(): void
    {
        $client = $this->createMock(RestClientInterface::class);
        $client->expects($this->once())
            ->method('get')
            ->willReturn([
                'ok' => true,
                'http_code' => 200,
                'headers' => ['x-wp-totalpages' => '1'],
                'json' => [
                    [
                        'id' => 12,
                        'slug' => 'exported-post',
                        'status' => 'publish',
                        'date' => '2026-12-05T10:00:00',
                        'title' => ['rendered' => 'Exported Post'],
                        'content' => ['rendered' => '<p>Hello export</p>'],
                    ],
                ],
            ]);

        $outDir = $this->tmpDir . '/export_out';
        $app = new Application($this->tmpDir, $client);
        $res = $app->execute(['quickwp', 'export', '--out=' . $outDir, '--json']);

        $this->assertSame(0, $res['code']);
        $data = json_decode($res['output'], true);
        $this->assertSame(1, $data['exported']);
        $this->assertFileExists($outDir . '/exported-post-12.json');
        $this->assertFileExists($outDir . '/exported-post-12.md');
    }
}
