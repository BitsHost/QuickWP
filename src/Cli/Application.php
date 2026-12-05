<?php

namespace QuickWP\Cli;

use QuickWP\Config\ConfigLoader;
use QuickWP\Content\MarkdownParser;
use QuickWP\Http\RestClientInterface;
use QuickWP\QuickWP;
use QuickWP\Service\SyncService;

/**
 * Zero-dependency CLI application for QuickWP multi-site operations.
 */
class Application
{
    private string $baseDir;
    private ?RestClientInterface $client;

    public function __construct(string $baseDir, ?RestClientInterface $client = null)
    {
        $this->baseDir = rtrim($baseDir, '/\\');
        $this->client = $client;
    }

    /**
     * Execute CLI arguments and return structured exit code + output string.
     *
     * @param array<int, string> $argv
     * @return array{code: int, output: string}
     */
    public function execute(array $argv): array
    {
        $args = array_slice($argv, 1);
        $command = $args[0] ?? 'help';
        $options = $this->parseOptions(array_slice($args, 1));
        $asJson = !empty($options['json']);

        if (in_array($command, ['help', '--help', '-h'], true)) {
            return ['code' => 0, 'output' => $this->helpText()];
        }

        return match ($command) {
            'site:list' => $this->cmdSiteList($asJson),
            'site:check' => $this->cmdSiteCheck($options, $asJson),
            'post:list' => $this->cmdPostList($options, $asJson),
            'post:create' => $this->cmdPostCreate($options, $asJson),
            'media:upload' => $this->cmdMediaUpload($options, $asJson),
            'export' => $this->cmdExport($options, $asJson),
            'sync' => $this->cmdSync($options, $asJson),
            'ai:draft' => $this->cmdAiDraft($options, $asJson),
            'ai:refine' => $this->cmdAiRefine($options, $asJson),
            default => [
                'code' => 1,
                'output' => $this->formatError("Unknown command: {$command}. Run 'quickwp help' for usage.", $asJson),
            ],
        };
    }

    /**
     * Parse --key=value and --flag CLI options.
     *
     * @param array<int, string> $rawArgs
     * @return array<string, string|bool>
     */
    public function parseOptions(array $rawArgs): array
    {
        $opts = [];
        $count = count($rawArgs);

        for ($i = 0; $i < $count; $i++) {
            $arg = $rawArgs[$i];
            if (!str_starts_with($arg, '--')) {
                continue;
            }

            $body = substr($arg, 2);
            $eqPos = strpos($body, '=');
            if ($eqPos !== false) {
                $key = substr($body, 0, $eqPos);
                $val = substr($body, $eqPos + 1);
                $opts[$key] = $val;
            } else {
                // Check if next token is a value (not starting with --)
                if (isset($rawArgs[$i + 1]) && !str_starts_with($rawArgs[$i + 1], '--')) {
                    $opts[$body] = $rawArgs[$i + 1];
                    $i++;
                } else {
                    $opts[$body] = true;
                }
            }
        }

        return $opts;
    }

    /**
     * Build a QuickWP instance for a given site key without web AccessControl enforcement.
     */
    private function createQuickWP(string $siteKey = ''): QuickWP
    {
        $loader = new ConfigLoader($this->baseDir);
        if ($siteKey === '') {
            $siteKey = $loader->getDefaultSiteKey();
        }
        $config = $loader->createSiteConfig($siteKey);
        return new QuickWP($config, $this->client);
    }

    /**
     * @return array{code: int, output: string}
     */
    private function cmdSiteList(bool $asJson): array
    {
        $loader = new ConfigLoader($this->baseDir);
        $sites = $loader->getSites();
        $default = $loader->getDefaultSiteKey();

        if ($asJson) {
            return ['code' => 0, 'output' => $this->toJson(['ok' => true, 'default_site' => $default, 'sites' => $sites])];
        }

        if (empty($sites)) {
            return ['code' => 0, 'output' => "No sites configured in quick-sites.php (using quick-config.php default).\n"];
        }

        $lines = ["Configured sites:"];
        foreach ($sites as $key => $site) {
            $marker = $key === $default ? ' (default)' : '';
            $label = (string) ($site['label'] ?? $key);
            $endpoint = (string) ($site['posts_endpoint'] ?? '');
            $lines[] = sprintf("  - %s%s: %s [%s]", $key, $marker, $label, $endpoint);
        }

        return ['code' => 0, 'output' => implode("\n", $lines) . "\n"];
    }

    /**
     * @param array<string, string|bool> $options
     * @return array{code: int, output: string}
     */
    private function cmdSiteCheck(array $options, bool $asJson): array
    {
        $loader = new ConfigLoader($this->baseDir);
        $siteKeys = [];

        if (!empty($options['all'])) {
            $siteKeys = array_keys($loader->getSites());
            if (empty($siteKeys)) {
                $siteKeys = [''];
            }
        } else {
            $siteKeys = [is_string($options['site'] ?? null) ? $options['site'] : $loader->getDefaultSiteKey()];
        }

        $reports = [];
        $allOk = true;

        foreach ($siteKeys as $key) {
            $qwp = $this->createQuickWP($key);
            $check = $qwp->health()->check();
            $reports[$key !== '' ? $key : 'default'] = $check;
            if (empty($check['ok'])) {
                $allOk = false;
            }
        }

        if ($asJson) {
            return ['code' => $allOk ? 0 : 1, 'output' => $this->toJson(['ok' => $allOk, 'results' => $reports])];
        }

        $lines = [];
        foreach ($reports as $key => $r) {
            $status = !empty($r['ok']) ? 'OK  ' : 'FAIL';
            $latency = (int) ($r['latency_ms'] ?? 0);
            $detail = !empty($r['ok'])
                ? sprintf('%s | user: %s', (string) ($r['site']['name'] ?? ''), (string) ($r['user']['name'] ?? ''))
                : (string) ($r['error'] ?? 'Unknown error');
            $lines[] = sprintf("[%s] %-14s (%4d ms) %s", $status, $key, $latency, $detail);
        }

        return ['code' => $allOk ? 0 : 1, 'output' => implode("\n", $lines) . "\n"];
    }

    /**
     * @param array<string, string|bool> $options
     * @return array{code: int, output: string}
     */
    private function cmdPostList(array $options, bool $asJson): array
    {
        $siteKey = is_string($options['site'] ?? null) ? $options['site'] : '';
        $type = is_string($options['type'] ?? null) ? $options['type'] : 'post';
        $status = is_string($options['status'] ?? null) ? $options['status'] : 'any';
        $perPage = is_string($options['per-page'] ?? null) ? max(1, (int) $options['per-page']) : 10;
        $search = is_string($options['search'] ?? null) ? $options['search'] : '';

        $qwp = $this->createQuickWP($siteKey);
        $service = $type === 'page' ? $qwp->pages() : $qwp->posts();

        $params = [
            'per_page' => $perPage,
            'status' => $status,
            '_fields' => 'id,title,status,date,slug,link',
        ];
        if ($search !== '') {
            $params['search'] = $search;
        }

        $res = $service->list($params);
        if (!QuickWP::isSuccess($res)) {
            return ['code' => 1, 'output' => $this->formatError(QuickWP::getError($res), $asJson)];
        }

        $items = is_array($res['json']) ? $res['json'] : [];
        if ($asJson) {
            return ['code' => 0, 'output' => $this->toJson(['ok' => true, 'count' => count($items), 'items' => $items])];
        }

        if (empty($items)) {
            return ['code' => 0, 'output' => "No {$type}s found.\n"];
        }

        $lines = [];
        foreach ($items as $item) {
            $id = (int) ($item['id'] ?? 0);
            $st = (string) ($item['status'] ?? '');
            $title = is_array($item['title'] ?? null) ? ($item['title']['rendered'] ?? '') : ($item['title'] ?? '');
            $title = html_entity_decode(strip_tags((string) $title), ENT_QUOTES, 'UTF-8');
            $lines[] = sprintf("#%-6d [%-7s] %s", $id, $st, $title);
        }

        return ['code' => 0, 'output' => implode("\n", $lines) . "\n"];
    }

    /**
     * @param array<string, string|bool> $options
     * @return array{code: int, output: string}
     */
    private function cmdPostCreate(array $options, bool $asJson): array
    {
        $siteKey = is_string($options['site'] ?? null) ? $options['site'] : '';
        $type = is_string($options['type'] ?? null) ? $options['type'] : 'post';
        $qwp = $this->createQuickWP($siteKey);

        $data = [];
        $featuredImagePath = is_string($options['featured-image'] ?? null) ? $options['featured-image'] : '';

        if (is_string($options['file'] ?? null)) {
            $filePath = $options['file'];
            if (!is_file($filePath) || !is_readable($filePath)) {
                return ['code' => 1, 'output' => $this->formatError("File not found or not readable: {$filePath}", $asJson)];
            }

            $raw = (string) file_get_contents($filePath);
            $parsed = MarkdownParser::parseDocument($raw);
            $meta = $parsed['meta'];

            if (!empty($meta['title'])) $data['title'] = (string) $meta['title'];
            if (!empty($meta['slug'])) $data['slug'] = (string) $meta['slug'];
            if (!empty($meta['status'])) $data['status'] = (string) $meta['status'];
            if (!empty($meta['excerpt'])) $data['excerpt'] = (string) $meta['excerpt'];
            if (!empty($meta['date'])) $data['date'] = (string) $meta['date'];
            if (!empty($meta['template'])) $data['template'] = (string) $meta['template'];
            if (!empty($meta['categories'])) $data['categories'] = $meta['categories'];
            if (!empty($meta['tags'])) $data['tags'] = $meta['tags'];
            if ($featuredImagePath === '' && !empty($meta['featured_image']) && is_string($meta['featured_image'])) {
                $candidate = $meta['featured_image'];
                $featuredImagePath = is_file($candidate) ? $candidate : dirname($filePath) . DIRECTORY_SEPARATOR . $candidate;
            }
            $data['content'] = $parsed['html'];
        }

        // CLI flags override frontmatter
        if (is_string($options['title'] ?? null)) $data['title'] = $options['title'];
        if (is_string($options['content'] ?? null)) $data['content'] = $options['content'];
        if (is_string($options['status'] ?? null)) $data['status'] = $options['status'];
        if (is_string($options['slug'] ?? null)) $data['slug'] = $options['slug'];
        if (is_string($options['categories'] ?? null)) $data['categories'] = $options['categories'];
        if (is_string($options['tags'] ?? null)) $data['tags'] = $options['tags'];
        if (empty($data['status'])) $data['status'] = 'draft';

        if (empty($data['title']) || empty($data['content'])) {
            return ['code' => 1, 'output' => $this->formatError('Title and content are required (use --file=article.md or --title & --content).', $asJson)];
        }

        // Auto-upload local featured image if provided
        if ($featuredImagePath !== '' && is_file($featuredImagePath)) {
            $uploadRes = $qwp->media()->uploadFromPath($featuredImagePath, ['title' => (string) $data['title']]);
            if (!QuickWP::isSuccess($uploadRes)) {
                return ['code' => 1, 'output' => $this->formatError('Featured image upload failed: ' . QuickWP::getError($uploadRes), $asJson)];
            }
            $mediaId = QuickWP::getId($uploadRes);
            if ($mediaId !== null) {
                $data['featured_media'] = $mediaId;
            }
        }

        $service = $type === 'page' ? $qwp->pages() : $qwp->posts();
        $res = $service->create($data);

        if (!QuickWP::isSuccess($res)) {
            return ['code' => 1, 'output' => $this->formatError(QuickWP::getError($res), $asJson)];
        }

        $id = QuickWP::getId($res);
        $link = QuickWP::getLink($res);

        if ($data['status'] === 'publish') {
            $qwp->webhooks()->dispatch($type . '.published', [
                'id' => $id,
                'title' => $data['title'],
                'link' => $link,
                'site' => $siteKey,
            ]);
        }

        if ($asJson) {
            return ['code' => 0, 'output' => $this->toJson(['ok' => true, 'id' => $id, 'link' => $link, 'status' => $data['status']])];
        }

        return ['code' => 0, 'output' => sprintf("Created %s #%d (%s): %s\n", $type, (int) $id, (string) $data['status'], (string) ($link ?? ''))];
    }

    /**
     * @param array<string, string|bool> $options
     * @return array{code: int, output: string}
     */
    private function cmdMediaUpload(array $options, bool $asJson): array
    {
        $siteKey = is_string($options['site'] ?? null) ? $options['site'] : '';
        $filePath = is_string($options['file'] ?? null) ? $options['file'] : '';

        if ($filePath === '') {
            return ['code' => 1, 'output' => $this->formatError('Missing required --file=/path/to/file option.', $asJson)];
        }

        $data = [];
        if (is_string($options['title'] ?? null)) $data['title'] = $options['title'];
        if (is_string($options['alt'] ?? null)) $data['alt_text'] = $options['alt'];
        if (is_string($options['post'] ?? null)) $data['post'] = (int) $options['post'];

        $qwp = $this->createQuickWP($siteKey);
        $res = $qwp->media()->uploadFromPath($filePath, $data);

        if (!QuickWP::isSuccess($res)) {
            return ['code' => 1, 'output' => $this->formatError(QuickWP::getError($res), $asJson)];
        }

        $mediaId = QuickWP::getId($res);
        $url = QuickWP::getLink($res);

        if (is_string($options['featured-for'] ?? null) && $mediaId !== null) {
            $qwp->media()->setFeaturedImage((int) $options['featured-for'], $mediaId);
        }

        if ($asJson) {
            return ['code' => 0, 'output' => $this->toJson(['ok' => true, 'id' => $mediaId, 'url' => $url])];
        }

        return ['code' => 0, 'output' => sprintf("Uploaded media #%d: %s\n", (int) $mediaId, (string) ($url ?? ''))];
    }

    /**
     * @param array<string, string|bool> $options
     * @return array{code: int, output: string}
     */
    private function cmdExport(array $options, bool $asJson): array
    {
        $siteKey = is_string($options['site'] ?? null) ? $options['site'] : '';
        $type = is_string($options['type'] ?? null) ? $options['type'] : 'post';
        $status = is_string($options['status'] ?? null) ? $options['status'] : 'any';
        $outDir = is_string($options['out'] ?? null) ? $options['out'] : '';

        if ($outDir === '') {
            return ['code' => 1, 'output' => $this->formatError('Missing required --out=./backup-dir option.', $asJson)];
        }

        $qwp = $this->createQuickWP($siteKey);
        $service = $type === 'page' ? $qwp->pages() : $qwp->posts();
        $res = $service->listAll(['status' => $status]);

        if (!QuickWP::isSuccess($res)) {
            return ['code' => 1, 'output' => $this->formatError(QuickWP::getError($res), $asJson)];
        }

        if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
            return ['code' => 1, 'output' => $this->formatError("Could not create export directory: {$outDir}", $asJson)];
        }

        $items = is_array($res['json']) ? $res['json'] : [];
        $exported = 0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = (int) ($item['id'] ?? 0);
            $slug = preg_replace('/[^a-zA-Z0-9_-]/', '-', (string) ($item['slug'] ?? 'item')) ?? 'item';
            $baseName = rtrim($outDir, '/\\') . DIRECTORY_SEPARATOR . sprintf('%s-%d', $slug, $id);

            file_put_contents($baseName . '.json', json_encode($item, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $title = is_array($item['title'] ?? null) ? (string) ($item['title']['rendered'] ?? '') : (string) ($item['title'] ?? '');
            $content = is_array($item['content'] ?? null) ? (string) ($item['content']['rendered'] ?? '') : (string) ($item['content'] ?? '');
            $md = "---\n"
                . 'title: "' . str_replace('"', '\\"', html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8')) . "\"\n"
                . 'slug: ' . (string) ($item['slug'] ?? '') . "\n"
                . 'status: ' . (string) ($item['status'] ?? 'draft') . "\n"
                . 'date: ' . (string) ($item['date'] ?? '') . "\n"
                . "---\n\n"
                . $content . "\n";
            file_put_contents($baseName . '.md', $md);
            $exported++;
        }

        if ($asJson) {
            return ['code' => 0, 'output' => $this->toJson(['ok' => true, 'exported' => $exported, 'out' => $outDir])];
        }

        return ['code' => 0, 'output' => sprintf("Exported %d %s(s) to %s\n", $exported, $type, $outDir)];
    }

    /**
     * @param array<string, string|bool> $options
     * @return array{code: int, output: string}
     */
    private function cmdSync(array $options, bool $asJson): array
    {
        $from = is_string($options['from'] ?? null) ? $options['from'] : '';
        $to = is_string($options['to'] ?? null) ? $options['to'] : '';
        $type = is_string($options['type'] ?? null) ? $options['type'] : 'post';
        $id = is_string($options['id'] ?? null) ? (int) $options['id'] : 0;
        $status = is_string($options['status'] ?? null) ? $options['status'] : 'draft';
        $targetId = is_string($options['target-id'] ?? null) ? (int) $options['target-id'] : 0;

        if ($from === '' || $to === '' || $id <= 0) {
            return ['code' => 1, 'output' => $this->formatError('Usage: quickwp sync --from=staging --to=prod --id=83 [--type=post|page] [--status=draft]', $asJson)];
        }

        $sourceQwp = $this->createQuickWP($from);
        $targetQwp = $this->createQuickWP($to);
        $sync = new SyncService();

        $res = $sync->syncItem($sourceQwp, $targetQwp, $type, $id, [
            'status' => $status,
            'target_id' => $targetId,
        ]);

        if (!QuickWP::isSuccess($res)) {
            return ['code' => 1, 'output' => $this->formatError(QuickWP::getError($res), $asJson)];
        }

        $newId = QuickWP::getId($res);
        $link = QuickWP::getLink($res);

        if ($asJson) {
            return ['code' => 0, 'output' => $this->toJson(['ok' => true, 'from' => $from, 'to' => $to, 'source_id' => $id, 'target_id' => $newId, 'link' => $link])];
        }

        return ['code' => 0, 'output' => sprintf("Synced %s #%d (%s -> %s) => target #%d (%s)\n", $type, $id, $from, $to, (int) $newId, (string) ($link ?? ''))];
    }

    /**
     * @param array<string, string|bool> $options
     * @return array{code: int, output: string}
     */
    private function cmdAiDraft(array $options, bool $asJson): array
    {
        $siteKey = is_string($options['site'] ?? null) ? $options['site'] : '';
        $prompt = is_string($options['prompt'] ?? null) ? $options['prompt'] : '';
        $type = is_string($options['type'] ?? null) ? $options['type'] : 'post';
        $lang = is_string($options['lang'] ?? null) ? $options['lang'] : 'auto';
        $url = is_string($options['url'] ?? null) ? $options['url'] : '';

        if ($prompt === '') {
            return ['code' => 1, 'output' => $this->formatError('Usage: quickwp ai:draft --prompt="Write a summary about..." [--url=https://...] [--lang=ro] [--type=post|page]', $asJson)];
        }

        $qwp = $this->createQuickWP($siteKey);
        $res = $qwp->ai()->draftFromPrompt($prompt, [
            'type' => $type,
            'language' => $lang,
            'source_url' => $url,
            'create_draft' => true,
        ]);

        if (empty($res['ok'])) {
            return ['code' => 1, 'output' => $this->formatError((string) ($res['error'] ?? 'AI draft failed.'), $asJson)];
        }

        if ($asJson) {
            return ['code' => 0, 'output' => $this->toJson($res)];
        }

        return ['code' => 0, 'output' => sprintf(
            "AI Draft created #%d [%s/%s]: %s (%s)\n",
            (int) ($res['id'] ?? 0),
            (string) ($res['provider'] ?? ''),
            (string) ($res['model'] ?? ''),
            (string) ($res['draft']['title'] ?? ''),
            (string) ($res['link'] ?? '')
        )];
    }

    /**
     * @param array<string, string|bool> $options
     * @return array{code: int, output: string}
     */
    private function cmdAiRefine(array $options, bool $asJson): array
    {
        $siteKey = is_string($options['site'] ?? null) ? $options['site'] : '';
        $id = is_string($options['id'] ?? null) ? (int) $options['id'] : 0;
        $prompt = is_string($options['prompt'] ?? null) ? $options['prompt'] : '';
        $type = is_string($options['type'] ?? null) ? $options['type'] : 'post';
        $lang = is_string($options['lang'] ?? null) ? $options['lang'] : 'auto';
        $mode = is_string($options['mode'] ?? null) ? $options['mode'] : 'draft_copy';

        if ($id <= 0 || $prompt === '') {
            return ['code' => 1, 'output' => $this->formatError('Usage: quickwp ai:refine --id=83 --prompt="Shorten intro..." [--type=post|page] [--mode=draft_copy|update] [--lang=auto]', $asJson)];
        }

        $qwp = $this->createQuickWP($siteKey);
        $res = $qwp->ai()->refineExisting($type, $id, $prompt, [
            'language' => $lang,
            'save_mode' => $mode,
        ]);

        if (empty($res['ok'])) {
            return ['code' => 1, 'output' => $this->formatError((string) ($res['error'] ?? 'AI refine failed.'), $asJson)];
        }

        if ($asJson) {
            return ['code' => 0, 'output' => $this->toJson($res)];
        }

        return ['code' => 0, 'output' => sprintf(
            "AI Refined (%s) #%d => #%d [%s/%s]: %s (%s)\n",
            (string) ($res['save_mode'] ?? $mode),
            $id,
            (int) ($res['id'] ?? $id),
            (string) ($res['provider'] ?? ''),
            (string) ($res['model'] ?? ''),
            (string) ($res['draft']['title'] ?? ''),
            (string) ($res['link'] ?? '')
        )];
    }

    private function formatError(string $message, bool $asJson): string
    {
        if ($asJson) {
            return $this->toJson(['ok' => false, 'error' => $message]);
        }
        return "Error: {$message}\n";
    }

    /**
     * @param array<string, mixed> $data
     */
    private function toJson(array $data): string
    {
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return ($encoded !== false ? $encoded : '{}') . "\n";
    }

    private function helpText(): string
    {
        return <<<'TEXT'
QuickWP CLI (v3.0) — Multi-site WordPress REST API Toolkit

Usage:
  quickwp <command> [options]

Commands:
  site:list                                     List configured sites from quick-sites.php
  site:check [--site=key | --all]               Check REST connectivity & auth health
  post:list [--site=key] [--type=post|page]     List posts or pages
            [--status=any] [--per-page=10] [--search=term]
  post:create [--site=key] [--type=post|page]   Create post/page from Markdown file or flags
              [--file=article.md] [--title=...] [--content=...]
              [--status=draft|publish] [--featured-image=/path/to/img.jpg]
  media:upload [--site=key] --file=path         Upload local media file
               [--title=...] [--alt=...] [--featured-for=POST_ID]
  export [--site=key] [--type=post|page]        Export content as JSON + Markdown files
         --out=./backup
  sync --from=staging --to=prod --id=83         Sync a post/page between two sites
       [--type=post|page] [--status=draft] [--target-id=ID]
  ai:draft --prompt="..." [--url=https://...]   Generate a multilingual draft via AI Concierge
           [--lang=auto|ro|en] [--type=post|page] [--site=key]
  ai:refine --id=83 --prompt="..."              Refine an existing post/page via AI Concierge
            [--type=post|page] [--mode=draft_copy|update] [--lang=auto]

Global Options:
  --json                                        Output machine-readable JSON

TEXT;
    }
}
