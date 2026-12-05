<?php

namespace QuickWP\Ai;

use QuickWP\QuickWP;

/**
 * Provider-agnostic, multilanguage AI Concierge for QuickWP.
 *
 * Turns natural-language commands (typed or voice-transcribed, in any language)
 * into structured WordPress drafts using real site taxonomy context.
 * Strictly draft-first: never auto-publishes without human review.
 */
class AiConciergeService
{
    private QuickWP $qwp;
    private int $timeout = 45;

    /** @var (callable(string, string, array<int, string>): array{ok: bool, http_code: int, body: string, error: ?string})|null */
    private $httpSender;

    /** @var (callable(string): ?string)|null */
    private $urlFetcher;

    /**
     * @param (callable(string, string, array<int, string>): array{ok: bool, http_code: int, body: string, error: ?string})|null $httpSender
     * @param (callable(string): ?string)|null $urlFetcher
     */
    public function __construct(QuickWP $qwp, ?callable $httpSender = null, ?callable $urlFetcher = null)
    {
        $this->qwp = $qwp;
        $this->httpSender = $httpSender;
        $this->urlFetcher = $urlFetcher;
    }

    /**
     * Generate a structured WordPress draft from a natural-language instruction.
     *
     * @param string $instruction Natural-language request (any language)
     * @param array<string, mixed> $options Keys: type ('post'|'page'), language ('auto'|'ro'|'en'|...), source_url (string), create_draft (bool, default true)
     * @return array<string, mixed>
     */
    public function draftFromPrompt(string $instruction, array $options = []): array
    {
        $instruction = trim($instruction);
        if ($instruction === '') {
            return ['ok' => false, 'error' => 'Instruction prompt cannot be empty.'];
        }

        $config = $this->qwp->getConfig();
        if (!$config->isAiConfigured()) {
            return [
                'ok' => false,
                'error' => 'AI Concierge is not configured. Set ai_provider (gemini, openai, or ollama) and ai_api_key in quick-config.php.',
            ];
        }

        $provider = $config->getAiProvider();
        $model = $config->getAiModel();
        $type = (($options['type'] ?? 'post') === 'page') ? 'page' : 'post';
        $language = trim((string) ($options['language'] ?? 'auto'));
        $sourceUrl = trim((string) ($options['source_url'] ?? ''));
        $createDraft = !array_key_exists('create_draft', $options) || (bool) $options['create_draft'];

        // 1. Gather real WordPress taxonomy context (graceful fallback)
        $taxonomyContext = $type === 'post' ? $this->fetchTaxonomyContext() : ['categories' => [], 'tags' => []];

        // 2. Optionally fetch & clean source URL text for summarization
        $sourceText = '';
        if ($sourceUrl !== '') {
            $fetched = $this->fetchUrlText($sourceUrl);
            if ($fetched === null) {
                return ['ok' => false, 'error' => 'Could not fetch readable content from source_url: ' . $sourceUrl];
            }
            $sourceText = $fetched;
        }

        // 3. Build system & user prompts
        $systemPrompt = $this->buildSystemPrompt($type, $language, $taxonomyContext);
        $userPrompt = $instruction;
        if ($sourceText !== '') {
            $userPrompt .= "\n\n--- SOURCE URL ({$sourceUrl}) ---\n" . $sourceText;
        }

        // 4. Call configured AI provider
        $rawResponse = match ($provider) {
            'gemini' => $this->callGemini($systemPrompt, $userPrompt, $model, $config->getAiApiKey(), $config->getAiEndpoint()),
            'openai' => $this->callOpenAi($systemPrompt, $userPrompt, $model, $config->getAiApiKey(), $config->getAiEndpoint()),
            'ollama' => $this->callOllama($systemPrompt, $userPrompt, $model, $config->getAiEndpoint()),
            default => ['ok' => false, 'text' => '', 'error' => "Unsupported AI provider: {$provider}"],
        };

        if (empty($rawResponse['ok'])) {
            return [
                'ok' => false,
                'provider' => $provider,
                'model' => $model,
                'error' => (string) ($rawResponse['error'] ?? 'AI provider request failed.'),
            ];
        }

        // 5. Parse structured JSON from LLM response
        $draft = $this->parseDraftJson($rawResponse['text']);
        if ($draft === null) {
            return [
                'ok' => false,
                'provider' => $provider,
                'model' => $model,
                'error' => 'AI response was not valid JSON with title and content_html.',
                'raw_text' => $rawResponse['text'],
            ];
        }

        $result = [
            'ok' => true,
            'provider' => $provider,
            'model' => $model,
            'type' => $type,
            'draft' => $draft,
            'id' => null,
            'link' => null,
        ];

        // 6. Save as WordPress DRAFT (strictly draft-first)
        if ($createDraft) {
            $wpPayload = [
                'title' => $draft['title'],
                'content' => $draft['content_html'],
                'status' => 'draft',
            ];
            if ($draft['excerpt'] !== '') {
                $wpPayload['excerpt'] = $draft['excerpt'];
            }
            if ($draft['slug'] !== '') {
                $wpPayload['slug'] = $draft['slug'];
            }
            if ($type === 'post') {
                if (!empty($draft['category_ids'])) {
                    $wpPayload['categories'] = $draft['category_ids'];
                }
                if (!empty($draft['tag_ids'])) {
                    $wpPayload['tags'] = $draft['tag_ids'];
                }
            }

            $service = $type === 'page' ? $this->qwp->pages() : $this->qwp->posts();
            $wpRes = $service->create($wpPayload);

            if (!QuickWP::isSuccess($wpRes)) {
                return [
                    'ok' => false,
                    'provider' => $provider,
                    'model' => $model,
                    'draft' => $draft,
                    'error' => 'Draft generated, but WordPress save failed: ' . QuickWP::getError($wpRes),
                ];
            }

            $result['id'] = QuickWP::getId($wpRes);
            $result['link'] = QuickWP::getLink($wpRes);
        }

        return $result;
    }

    /**
     * Refine / edit an existing WordPress post or page using a natural-language instruction.
     *
     * @param string $type 'post' or 'page'
     * @param int $itemId Existing WordPress item ID
     * @param string $instruction Natural-language editing instruction (any language)
     * @param array<string, mixed> $options Keys: language ('auto'|'ro'|'en'|...), save_mode ('draft_copy'|'update'|'preview')
     * @return array<string, mixed>
     */
    public function refineExisting(string $type, int $itemId, string $instruction, array $options = []): array
    {
        $instruction = trim($instruction);
        if ($itemId <= 0) {
            return ['ok' => false, 'error' => 'Valid existing item ID is required.'];
        }
        if ($instruction === '') {
            return ['ok' => false, 'error' => 'Editing instruction cannot be empty.'];
        }

        $config = $this->qwp->getConfig();
        if (!$config->isAiConfigured()) {
            return [
                'ok' => false,
                'error' => 'AI Concierge is not configured. Set ai_provider (gemini, openai, or ollama) and ai_api_key in quick-config.php.',
            ];
        }

        $normalizedType = $type === 'page' ? 'page' : 'post';
        $service = $normalizedType === 'page' ? $this->qwp->pages() : $this->qwp->posts();

        // 1. Fetch existing WordPress item
        $existingRes = $service->get($itemId);
        if (!QuickWP::isSuccess($existingRes) || !is_array($existingRes['json'])) {
            return [
                'ok' => false,
                'error' => 'Could not load existing ' . $normalizedType . ' #' . $itemId . ': ' . QuickWP::getError($existingRes),
            ];
        }

        $existing = $existingRes['json'];
        $origTitle = is_array($existing['title'] ?? null)
            ? (string) ($existing['title']['raw'] ?? $existing['title']['rendered'] ?? '')
            : (string) ($existing['title'] ?? '');
        $origContent = is_array($existing['content'] ?? null)
            ? (string) ($existing['content']['raw'] ?? $existing['content']['rendered'] ?? '')
            : (string) ($existing['content'] ?? '');
        $origExcerpt = is_array($existing['excerpt'] ?? null)
            ? (string) ($existing['excerpt']['raw'] ?? $existing['excerpt']['rendered'] ?? '')
            : (string) ($existing['excerpt'] ?? '');
        $origSlug = (string) ($existing['slug'] ?? '');

        $provider = $config->getAiProvider();
        $model = $config->getAiModel();
        $language = trim((string) ($options['language'] ?? 'auto'));
        $saveMode = (string) ($options['save_mode'] ?? 'draft_copy');
        if (!in_array($saveMode, ['draft_copy', 'update', 'preview'], true)) {
            $saveMode = 'draft_copy';
        }

        // 2. Build refinement prompt
        $langRule = ($language === '' || $language === 'auto')
            ? 'Preserve the original article language unless the user explicitly asks to translate it.'
            : "Write the refined article in language: {$language}.";

        $systemPrompt = "You are QuickWP AI Concierge, an expert multilingual WordPress editor.\n"
            . "Task: Edit and refine an existing WordPress {$normalizedType} strictly according to the user's instruction.\n"
            . "{$langRule}\n"
            . "Preserve valid HTML formatting and existing links unless asked to change them.\n"
            . "Return ONLY a valid JSON object (no markdown commentary) with these exact keys:\n"
            . '{"title":"string","slug":"url-friendly-slug","excerpt":"short summary","content_html":"clean semantic HTML","notes":"brief summary of edits made"}';

        $userPrompt = "EDITING INSTRUCTION:\n{$instruction}\n\n"
            . "--- EXISTING {$normalizedType} (#{$itemId}) ---\n"
            . "Title: " . html_entity_decode(strip_tags($origTitle), ENT_QUOTES, 'UTF-8') . "\n"
            . "Slug: {$origSlug}\n"
            . "Excerpt: " . html_entity_decode(strip_tags($origExcerpt), ENT_QUOTES, 'UTF-8') . "\n"
            . "Content HTML:\n{$origContent}";

        // 3. Call configured AI provider
        $rawResponse = match ($provider) {
            'gemini' => $this->callGemini($systemPrompt, $userPrompt, $model, $config->getAiApiKey(), $config->getAiEndpoint()),
            'openai' => $this->callOpenAi($systemPrompt, $userPrompt, $model, $config->getAiApiKey(), $config->getAiEndpoint()),
            'ollama' => $this->callOllama($systemPrompt, $userPrompt, $model, $config->getAiEndpoint()),
            default => ['ok' => false, 'text' => '', 'error' => "Unsupported AI provider: {$provider}"],
        };

        if (empty($rawResponse['ok'])) {
            return [
                'ok' => false,
                'provider' => $provider,
                'model' => $model,
                'error' => (string) ($rawResponse['error'] ?? 'AI provider request failed.'),
            ];
        }

        // 4. Parse refined JSON
        $draft = $this->parseDraftJson($rawResponse['text']);
        if ($draft === null) {
            return [
                'ok' => false,
                'provider' => $provider,
                'model' => $model,
                'error' => 'AI response was not valid JSON with title and content_html.',
                'raw_text' => $rawResponse['text'],
            ];
        }

        $result = [
            'ok' => true,
            'provider' => $provider,
            'model' => $model,
            'type' => $normalizedType,
            'save_mode' => $saveMode,
            'source_id' => $itemId,
            'draft' => $draft,
            'id' => $itemId,
            'link' => null,
        ];

        if ($saveMode === 'preview') {
            return $result;
        }

        $wpPayload = [
            'title' => $draft['title'],
            'content' => $draft['content_html'],
        ];
        if ($draft['excerpt'] !== '') {
            $wpPayload['excerpt'] = $draft['excerpt'];
        }

        if ($saveMode === 'draft_copy') {
            $wpPayload['status'] = 'draft';
            if ($draft['slug'] !== '') {
                $wpPayload['slug'] = $draft['slug'] . '-draft';
            }
            $wpRes = $service->create($wpPayload);
        } else {
            // 'update' keeps existing status so a live post is not accidentally unpublished
            $wpRes = $service->update($itemId, $wpPayload);
        }

        if (!QuickWP::isSuccess($wpRes)) {
            return [
                'ok' => false,
                'provider' => $provider,
                'model' => $model,
                'draft' => $draft,
                'error' => 'Refinement generated, but WordPress save failed: ' . QuickWP::getError($wpRes),
            ];
        }

        $result['id'] = QuickWP::getId($wpRes) ?? $itemId;
        $result['link'] = QuickWP::getLink($wpRes);

        return $result;
    }

    /**
     * Extract structured draft JSON from LLM output (tolerates ```json code fences).
     *
     * @return array{title: string, slug: string, excerpt: string, content_html: string, category_ids: array<int, int>, tag_ids: array<int, int>, notes: string}|null
     */
    public function parseDraftJson(string $rawText): ?array
    {
        $clean = trim($rawText);
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $clean, $m) === 1) {
            $clean = trim($m[1]);
        }

        $decoded = json_decode($clean, true);
        if (!is_array($decoded)) {
            return null;
        }

        $title = trim((string) ($decoded['title'] ?? ''));
        $contentHtml = trim((string) ($decoded['content_html'] ?? $decoded['content'] ?? ''));
        if ($title === '' || $contentHtml === '') {
            return null;
        }

        $catIds = [];
        if (is_array($decoded['category_ids'] ?? null)) {
            foreach ($decoded['category_ids'] as $cid) {
                $intId = (int) $cid;
                if ($intId > 0) {
                    $catIds[] = $intId;
                }
            }
        }

        $tagIds = [];
        if (is_array($decoded['tag_ids'] ?? null)) {
            foreach ($decoded['tag_ids'] as $tid) {
                $intId = (int) $tid;
                if ($intId > 0) {
                    $tagIds[] = $intId;
                }
            }
        }

        return [
            'title' => $title,
            'slug' => trim((string) ($decoded['slug'] ?? '')),
            'excerpt' => trim((string) ($decoded['excerpt'] ?? '')),
            'content_html' => $contentHtml,
            'category_ids' => array_values(array_unique($catIds)),
            'tag_ids' => array_values(array_unique($tagIds)),
            'notes' => trim((string) ($decoded['notes'] ?? '')),
        ];
    }

    /**
     * @return array{categories: array<int, array{id: int, name: string}>, tags: array<int, array{id: int, name: string}>}
     */
    private function fetchTaxonomyContext(): array
    {
        $categories = [];
        $tags = [];

        $catRes = $this->qwp->taxonomy()->listCategories(['per_page' => 50, '_fields' => 'id,name']);
        if (QuickWP::isSuccess($catRes) && is_array($catRes['json'])) {
            foreach ($catRes['json'] as $c) {
                if (is_array($c) && isset($c['id'], $c['name'])) {
                    $categories[] = ['id' => (int) $c['id'], 'name' => (string) $c['name']];
                }
            }
        }

        $tagRes = $this->qwp->taxonomy()->listTags(['per_page' => 50, '_fields' => 'id,name']);
        if (QuickWP::isSuccess($tagRes) && is_array($tagRes['json'])) {
            foreach ($tagRes['json'] as $t) {
                if (is_array($t) && isset($t['id'], $t['name'])) {
                    $tags[] = ['id' => (int) $t['id'], 'name' => (string) $t['name']];
                }
            }
        }

        return ['categories' => $categories, 'tags' => $tags];
    }

    /**
     * @param array{categories: array<int, array{id: int, name: string}>, tags: array<int, array{id: int, name: string}>} $taxonomyContext
     */
    private function buildSystemPrompt(string $type, string $language, array $taxonomyContext): string
    {
        $langRule = ($language === '' || $language === 'auto')
            ? 'Write in the exact same language as the user instruction.'
            : "Write the entire article in language: {$language}.";

        $taxJson = json_encode($taxonomyContext, JSON_UNESCAPED_UNICODE);

        return "You are QuickWP AI Concierge, an expert multilingual WordPress editor.\n"
            . "Task: Create a clean, well-structured WordPress {$type} draft.\n"
            . "{$langRule}\n"
            . "Available WordPress taxonomies (ONLY pick IDs from this list, or empty arrays if none match): {$taxJson}\n"
            . "Return ONLY a valid JSON object (no markdown commentary) with these exact keys:\n"
            . '{"title":"string","slug":"url-friendly-slug","excerpt":"short summary","content_html":"clean semantic HTML (<p>, <h2>, <ul>, <blockquote>)","category_ids":[1],"tag_ids":[2],"notes":"optional brief editorial note"}';
    }

    /**
     * @return array{ok: bool, text: string, error: ?string}
     */
    private function callGemini(string $systemPrompt, string $userPrompt, string $model, string $apiKey, string $customEndpoint): array
    {
        if ($customEndpoint !== '') {
            $base = $customEndpoint;
        } elseif (str_starts_with($apiKey, 'AQ.')) {
            // Vertex AI Express Mode API keys use aiplatform.googleapis.com
            $base = 'https://aiplatform.googleapis.com/v1/publishers/google';
        } else {
            // Standard Google AI Studio keys (AIza...)
            $base = 'https://generativelanguage.googleapis.com/v1beta';
        }

        $cleanModel = str_starts_with($model, 'models/') ? substr($model, 7) : $model;
        $url = $base . '/models/' . rawurlencode($cleanModel) . ':generateContent?key=' . rawurlencode($apiKey);

        $body = json_encode([
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $res = $this->postJson($url, $body, ['Content-Type: application/json']);
        if (!$res['ok']) {
            return ['ok' => false, 'text' => '', 'error' => $this->extractProviderError('Gemini', $res)];
        }

        $json = json_decode($res['body'], true);
        $text = is_array($json) ? (string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? '') : '';

        return $text !== ''
            ? ['ok' => true, 'text' => $text, 'error' => null]
            : ['ok' => false, 'text' => '', 'error' => 'Empty response from Gemini API.'];
    }

    /**
     * @return array{ok: bool, text: string, error: ?string}
     */
    private function callOpenAi(string $systemPrompt, string $userPrompt, string $model, string $apiKey, string $customEndpoint): array
    {
        $base = $customEndpoint !== '' ? $customEndpoint : 'https://api.openai.com/v1';
        $url = $base . '/chat/completions';

        $body = json_encode([
            'model' => $model,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $res = $this->postJson($url, $body, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ]);
        if (!$res['ok']) {
            return ['ok' => false, 'text' => '', 'error' => $this->extractProviderError('OpenAI', $res)];
        }

        $json = json_decode($res['body'], true);
        $text = is_array($json) ? (string) ($json['choices'][0]['message']['content'] ?? '') : '';

        return $text !== ''
            ? ['ok' => true, 'text' => $text, 'error' => null]
            : ['ok' => false, 'text' => '', 'error' => 'Empty response from OpenAI API.'];
    }

    /**
     * @return array{ok: bool, text: string, error: ?string}
     */
    private function callOllama(string $systemPrompt, string $userPrompt, string $model, string $customEndpoint): array
    {
        $base = $customEndpoint !== '' ? $customEndpoint : 'http://localhost:11434';
        $url = $base . '/api/chat';

        $body = json_encode([
            'model' => $model,
            'stream' => false,
            'format' => 'json',
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $res = $this->postJson($url, $body, ['Content-Type: application/json']);
        if (!$res['ok']) {
            return ['ok' => false, 'text' => '', 'error' => $this->extractProviderError('Ollama', $res)];
        }

        $json = json_decode($res['body'], true);
        $text = is_array($json) ? (string) ($json['message']['content'] ?? '') : '';

        return $text !== ''
            ? ['ok' => true, 'text' => $text, 'error' => null]
            : ['ok' => false, 'text' => '', 'error' => 'Empty response from Ollama API.'];
    }

    /**
     * Extract human-readable error message from a failed provider HTTP response.
     *
     * @param array{ok: bool, http_code: int, body: string, error: ?string} $res
     */
    private function extractProviderError(string $provider, array $res): string
    {
        if (!empty($res['error'])) {
            return $provider . ': ' . $res['error'];
        }

        $prefix = $provider . ' HTTP ' . $res['http_code'];
        $decoded = json_decode($res['body'], true);
        if (is_array($decoded)) {
            $msg = is_array($decoded['error'] ?? null)
                ? (string) ($decoded['error']['message'] ?? '')
                : (is_string($decoded['error'] ?? null) ? $decoded['error'] : (string) ($decoded['message'] ?? ''));
            if ($msg !== '') {
                return $prefix . ': ' . $msg;
            }
        }

        return $prefix;
    }

    /**
     * @param array<int, string> $headers
     * @return array{ok: bool, http_code: int, body: string, error: ?string}
     */
    private function postJson(string $url, string $body, array $headers): array
    {
        if ($this->httpSender !== null) {
            return ($this->httpSender)($url, $body, $headers);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => $this->qwp->getConfig()->verifySsl(),
            CURLOPT_SSL_VERIFYHOST => $this->qwp->getConfig()->verifySsl() ? 2 : 0,
        ]);

        $response = curl_exec($ch);
        $errNo = curl_errno($ch);
        $err = $errNo ? curl_error($ch) : null;
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'ok' => !$errNo && $httpCode >= 200 && $httpCode < 300,
            'http_code' => $httpCode,
            'body' => is_string($response) ? $response : '',
            'error' => $err,
        ];
    }

    /**
     * Fetch and strip readable text from an http(s) URL for summarization.
     */
    private function fetchUrlText(string $url): ?string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        if ($this->urlFetcher !== null) {
            $raw = ($this->urlFetcher)($url);
        } else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_HTTPGET => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_USERAGENT => 'QuickWP-Concierge/3.0',
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $raw = (is_string($body) && $code >= 200 && $code < 300) ? $body : null;
        }

        if ($raw === null || trim($raw) === '') {
            return null;
        }

        // Remove scripts/styles and collapse whitespace
        $cleaned = preg_replace('/<(script|style|noscript)\b[^>]*>.*?<\/\1>/is', ' ', $raw) ?? $raw;
        $cleaned = html_entity_decode(strip_tags($cleaned), ENT_QUOTES, 'UTF-8');
        $cleaned = preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned;
        $cleaned = trim($cleaned);

        return mb_substr($cleaned, 0, 12000);
    }
}
