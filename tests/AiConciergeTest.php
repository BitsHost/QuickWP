<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Ai\AiConciergeService;
use QuickWP\Config\SiteConfig;
use QuickWP\Http\RestClientInterface;
use QuickWP\QuickWP;

class AiConciergeTest extends TestCase
{
    public function testSiteConfigAiDefaultsAndDetection(): void
    {
        $none = new SiteConfig([]);
        $this->assertFalse($none->isAiConfigured());
        $this->assertSame('', $none->getAiModel());

        $geminiNoKey = new SiteConfig(['ai_provider' => 'gemini']);
        $this->assertFalse($geminiNoKey->isAiConfigured());

        $gemini = new SiteConfig(['ai_provider' => 'gemini', 'ai_api_key' => 'key-123']);
        $this->assertTrue($gemini->isAiConfigured());
        $this->assertSame('gemini-2.5-flash', $gemini->getAiModel());

        $openai = new SiteConfig(['ai_provider' => 'openai', 'ai_api_key' => 'sk-123']);
        $this->assertTrue($openai->isAiConfigured());
        $this->assertSame('gpt-4o-mini', $openai->getAiModel());

        // Local Ollama does not require API key
        $ollama = new SiteConfig(['ai_provider' => 'ollama']);
        $this->assertTrue($ollama->isAiConfigured());
        $this->assertSame('llama3.2', $ollama->getAiModel());
    }

    public function testParseDraftJsonHandlesFencedAndPlainJson(): void
    {
        $qwp = QuickWP::withConfig([]);
        $service = new AiConciergeService($qwp);

        $fenced = "```json\n{\"title\":\"Rezumat AI\",\"slug\":\"rezumat-ai\",\"excerpt\":\"Scurt\",\"content_html\":\"<p>Text</p>\",\"category_ids\":[2,\"2\",0],\"tag_ids\":[5]}\n```";
        $parsed = $service->parseDraftJson($fenced);

        $this->assertNotNull($parsed);
        $this->assertSame('Rezumat AI', $parsed['title']);
        $this->assertSame('rezumat-ai', $parsed['slug']);
        $this->assertSame([2], $parsed['category_ids']);
        $this->assertSame([5], $parsed['tag_ids']);

        $this->assertNull($service->parseDraftJson('not json'));
        $this->assertNull($service->parseDraftJson('{"title":"Missing content"}'));
    }

    public function testDraftFromPromptWithGeminiCreatesWordPressDraftWithTaxonomyAndUrlSummary(): void
    {
        $wpClient = $this->createMock(RestClientInterface::class);
        $wpClient->expects($this->exactly(2))
            ->method('get')
            ->willReturnOnConsecutiveCalls(
                ['ok' => true, 'http_code' => 200, 'json' => [['id' => 3, 'name' => 'News']]],
                ['ok' => true, 'http_code' => 200, 'json' => [['id' => 9, 'name' => 'AI']]]
            );

        $wpClient->expects($this->once())
            ->method('postJson')
            ->with(
                'https://example.com/wp-json/wp/v2/posts',
                $this->callback(function (array $payload): bool {
                    return ($payload['title'] ?? null) === 'Rezumat QuickWP'
                        && ($payload['status'] ?? null) === 'draft'
                        && ($payload['categories'] ?? null) === [3]
                        && ($payload['tags'] ?? null) === [9];
                }),
                'admin',
                'pass',
                true
            )
            ->willReturn(['ok' => true, 'http_code' => 201, 'json' => ['id' => 701, 'link' => 'https://example.com/?p=701']]);

        $config = new SiteConfig([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'wp_username' => 'admin',
            'wp_app_password' => 'pass',
            'ai_provider' => 'gemini',
            'ai_api_key' => 'gem-key',
        ]);

        $capturedUrl = '';
        $httpSender = static function (string $url, string $body, array $headers) use (&$capturedUrl): array {
            $capturedUrl = $url;
            $draftJson = json_encode([
                'title' => 'Rezumat QuickWP',
                'slug' => 'rezumat-quickwp',
                'excerpt' => 'Pe scurt',
                'content_html' => '<p>Continut generat.</p>',
                'category_ids' => [3],
                'tag_ids' => [9],
                'notes' => 'Generated in RO',
            ]);
            return [
                'ok' => true,
                'http_code' => 200,
                'body' => json_encode(['candidates' => [['content' => ['parts' => [['text' => $draftJson]]]]]]) ?: '{}',
                'error' => null,
            ];
        };

        $urlFetcher = static fn (string $u): string => '<html><body><h1>Source</h1><script>evil()</script><p>Important article content.</p></body></html>';

        $qwp = new QuickWP($config, $wpClient);
        $ai = new AiConciergeService($qwp, $httpSender, $urlFetcher);

        $res = $ai->draftFromPrompt('Fă un rezumat în română', [
            'language' => 'ro',
            'source_url' => 'https://news.example.com/post',
        ]);

        $this->assertTrue($res['ok']);
        $this->assertSame('gemini', $res['provider']);
        $this->assertSame(701, $res['id']);
        $this->assertStringContainsString('generativelanguage.googleapis.com', $capturedUrl);
    }

    public function testDraftFromPromptWithOpenAiAndOllamaWithoutSaving(): void
    {
        $openAiConfig = new SiteConfig([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'ai_provider' => 'openai',
            'ai_api_key' => 'sk-test',
        ]);

        $openAiSender = static function (string $url, string $body, array $headers): array {
            $draftJson = json_encode(['title' => 'OpenAI Title', 'content_html' => '<p>OpenAI body</p>']);
            return [
                'ok' => true,
                'http_code' => 200,
                'body' => json_encode(['choices' => [['message' => ['content' => $draftJson]]]]) ?: '{}',
                'error' => null,
            ];
        };

        $aiOpenAi = new AiConciergeService(new QuickWP($openAiConfig, $this->createMock(RestClientInterface::class)), $openAiSender);
        $res1 = $aiOpenAi->draftFromPrompt('Write a post', ['type' => 'page', 'create_draft' => false]);
        $this->assertTrue($res1['ok']);
        $this->assertSame('OpenAI Title', $res1['draft']['title']);
        $this->assertNull($res1['id']);

        $ollamaConfig = new SiteConfig([
            'posts_endpoint' => 'https://example.com/wp-json/wp/v2/posts',
            'ai_provider' => 'ollama',
        ]);

        $ollamaSender = static function (string $url, string $body, array $headers): array {
            $draftJson = json_encode(['title' => 'Ollama Title', 'content_html' => '<p>Local LLM body</p>']);
            return [
                'ok' => true,
                'http_code' => 200,
                'body' => json_encode(['message' => ['content' => $draftJson]]) ?: '{}',
                'error' => null,
            ];
        };

        $aiOllama = new AiConciergeService(new QuickWP($ollamaConfig, $this->createMock(RestClientInterface::class)), $ollamaSender);
        $res2 = $aiOllama->draftFromPrompt('Write locally', ['type' => 'page', 'create_draft' => false]);
        $this->assertTrue($res2['ok']);
        $this->assertSame('Ollama Title', $res2['draft']['title']);
    }

    public function testRejectsUnconfiguredProviderAndNonHttpSourceUrl(): void
    {
        $unconfigured = new AiConciergeService(QuickWP::withConfig([]));
        $res = $unconfigured->draftFromPrompt('Hello');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('not configured', (string) $res['error']);

        $ollama = new AiConciergeService(new QuickWP(new SiteConfig(['ai_provider' => 'ollama']), $this->createMock(RestClientInterface::class)));
        $badUrl = $ollama->draftFromPrompt('Summarize', ['type' => 'page', 'source_url' => 'file:///etc/passwd']);
        $this->assertFalse($badUrl['ok']);
        $this->assertStringContainsString('source_url', (string) $badUrl['error']);
    }
}
