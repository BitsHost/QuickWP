<?php

namespace QuickWP\Mcp;

use QuickWP\Config\ConfigLoader;
use QuickWP\Content\MarkdownParser;
use QuickWP\Http\RestClientInterface;
use QuickWP\QuickWP;
use QuickWP\Service\SyncService;

/**
 * Zero-dependency Model Context Protocol (MCP) JSON-RPC 2.0 server over stdio.
 * Exposes QuickWP multi-site WordPress operations safely to AI agents and IDEs
 * without exposing WordPress Application Passwords in prompts.
 */
class McpServer
{
    public const PROTOCOL_VERSION = '2024-11-05';
    public const SERVER_NAME = 'quickwp-mcp';
    public const SERVER_VERSION = '3.0.0';

    private string $baseDir;
    private ?RestClientInterface $client;

    public function __construct(string $baseDir, ?RestClientInterface $client = null)
    {
        $this->baseDir = rtrim($baseDir, '/\\');
        $this->client = $client;
    }

    /**
     * Run the blocking stdio JSON-RPC line loop.
     *
     * @param resource $in
     * @param resource $out
     */
    public function serve($in, $out): void
    {
        while (($line = fgets($in)) !== false) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $response = $this->handleJsonLine($trimmed);
            if ($response !== null) {
                fwrite($out, $response . "\n");
                fflush($out);
            }
        }
    }

    /**
     * Handle a single raw JSON-RPC line and return a JSON response line (or null for notifications).
     */
    public function handleJsonLine(string $line): ?string
    {
        $decoded = json_decode($line, true);
        if (!is_array($decoded)) {
            $err = [
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => [
                    'code' => -32700,
                    'message' => 'Parse error: invalid JSON.',
                ],
            ];
            return $this->encodeJson($err);
        }

        $response = $this->handleMessage($decoded);
        return $response !== null ? $this->encodeJson($response) : null;
    }

    /**
     * Dispatch a decoded JSON-RPC 2.0 message.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function handleMessage(array $request): ?array
    {
        $method = (string) ($request['method'] ?? '');
        $hasId = array_key_exists('id', $request);
        $id = $request['id'] ?? null;
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];

        // Notifications (no id) do not receive responses
        if (!$hasId || str_starts_with($method, 'notifications/')) {
            return null;
        }

        return match ($method) {
            'initialize' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'protocolVersion' => self::PROTOCOL_VERSION,
                    'capabilities' => [
                        'tools' => new \stdClass(),
                    ],
                    'serverInfo' => [
                        'name' => self::SERVER_NAME,
                        'version' => self::SERVER_VERSION,
                    ],
                ],
            ],
            'ping' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => new \stdClass(),
            ],
            'tools/list' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'tools' => $this->getToolDefinitions(),
                ],
            ],
            'tools/call' => $this->handleToolCall($id, $params),
            default => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -32601,
                    'message' => "Method not found: {$method}",
                ],
            ],
        };
    }

    /**
     * Return all MCP tool definitions with JSON Schema.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getToolDefinitions(): array
    {
        $siteProp = ['type' => 'string', 'description' => 'Site key from quick-sites.php (defaults to default_site)'];

        return [
            [
                'name' => 'quickwp_list_sites',
                'description' => 'List all configured WordPress sites (keys, labels, endpoints; credentials are never returned).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new \stdClass(),
                ],
            ],
            [
                'name' => 'quickwp_health_check',
                'description' => 'Check WordPress REST API reachability, Application Password auth, user roles, and latency.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'site' => $siteProp,
                    ],
                ],
            ],
            [
                'name' => 'quickwp_list_posts',
                'description' => 'List WordPress posts or pages with optional status and search filters.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'site' => $siteProp,
                        'type' => ['type' => 'string', 'enum' => ['post', 'page'], 'default' => 'post'],
                        'status' => ['type' => 'string', 'default' => 'any'],
                        'per_page' => ['type' => 'integer', 'default' => 10],
                        'search' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'quickwp_get_post',
                'description' => 'Fetch a single WordPress post or page by ID.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['id'],
                    'properties' => [
                        'site' => $siteProp,
                        'type' => ['type' => 'string', 'enum' => ['post', 'page'], 'default' => 'post'],
                        'id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'quickwp_create_post',
                'description' => 'Create a WordPress post or page (defaults to draft for safety). Supports Markdown or HTML content.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['title'],
                    'properties' => [
                        'site' => $siteProp,
                        'type' => ['type' => 'string', 'enum' => ['post', 'page'], 'default' => 'post'],
                        'title' => ['type' => 'string'],
                        'content' => ['type' => 'string', 'description' => 'HTML content (optional if markdown is provided)'],
                        'markdown' => ['type' => 'string', 'description' => 'Markdown content auto-converted to clean HTML'],
                        'excerpt' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'publish', 'pending', 'private', 'future'], 'default' => 'draft'],
                        'slug' => ['type' => 'string'],
                        'date' => ['type' => 'string', 'description' => 'ISO-8601 publish/schedule date (e.g. 2026-12-06T10:00:00)'],
                        'categories' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'featured_media' => ['type' => 'integer'],
                        'template' => ['type' => 'string'],
                        'meta' => ['type' => 'object'],
                        'acf' => ['type' => 'object'],
                    ],
                ],
            ],
            [
                'name' => 'quickwp_update_post',
                'description' => 'Update an existing WordPress post or page by ID.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['id'],
                    'properties' => [
                        'site' => $siteProp,
                        'type' => ['type' => 'string', 'enum' => ['post', 'page'], 'default' => 'post'],
                        'id' => ['type' => 'integer'],
                        'title' => ['type' => 'string'],
                        'content' => ['type' => 'string'],
                        'markdown' => ['type' => 'string'],
                        'excerpt' => ['type' => 'string'],
                        'status' => ['type' => 'string'],
                        'slug' => ['type' => 'string'],
                        'date' => ['type' => 'string'],
                        'categories' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'featured_media' => ['type' => 'integer'],
                        'template' => ['type' => 'string'],
                        'meta' => ['type' => 'object'],
                        'acf' => ['type' => 'object'],
                    ],
                ],
            ],
            [
                'name' => 'quickwp_list_taxonomies',
                'description' => 'List existing WordPress categories and tags (with IDs) so posts use valid taxonomy IDs.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'site' => $siteProp,
                    ],
                ],
            ],
            [
                'name' => 'quickwp_upload_media',
                'description' => 'Upload a local image/file from disk to the WordPress Media Library.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['file_path'],
                    'properties' => [
                        'site' => $siteProp,
                        'file_path' => ['type' => 'string', 'description' => 'Path to local readable file'],
                        'title' => ['type' => 'string'],
                        'alt_text' => ['type' => 'string'],
                        'featured_for_post_id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'quickwp_list_comments',
                'description' => 'List WordPress comments filtered by moderation status.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'site' => $siteProp,
                        'status' => ['type' => 'string', 'enum' => ['hold', 'approve', 'spam', 'all'], 'default' => 'hold'],
                        'per_page' => ['type' => 'integer', 'default' => 20],
                    ],
                ],
            ],
            [
                'name' => 'quickwp_moderate_comment',
                'description' => 'Moderate a WordPress comment (approve, unapprove, spam, or delete).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['id', 'action'],
                    'properties' => [
                        'site' => $siteProp,
                        'id' => ['type' => 'integer'],
                        'action' => ['type' => 'string', 'enum' => ['approve', 'unapprove', 'spam', 'delete']],
                    ],
                ],
            ],
            [
                'name' => 'quickwp_sync_item',
                'description' => 'Copy or update a post/page from one configured WordPress site to another (defaults to draft).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['from', 'to', 'id'],
                    'properties' => [
                        'from' => ['type' => 'string', 'description' => 'Source site key'],
                        'to' => ['type' => 'string', 'description' => 'Target site key'],
                        'type' => ['type' => 'string', 'enum' => ['post', 'page'], 'default' => 'post'],
                        'id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'default' => 'draft'],
                        'target_id' => ['type' => 'integer'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Execute a tools/call request.
     *
     * @param mixed $id
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handleToolCall($id, array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        try {
            $result = match ($name) {
                'quickwp_list_sites' => $this->toolListSites(),
                'quickwp_health_check' => $this->toolHealthCheck($args),
                'quickwp_list_posts' => $this->toolListPosts($args),
                'quickwp_get_post' => $this->toolGetPost($args),
                'quickwp_create_post' => $this->toolCreatePost($args),
                'quickwp_update_post' => $this->toolUpdatePost($args),
                'quickwp_list_taxonomies' => $this->toolListTaxonomies($args),
                'quickwp_upload_media' => $this->toolUploadMedia($args),
                'quickwp_list_comments' => $this->toolListComments($args),
                'quickwp_moderate_comment' => $this->toolModerateComment($args),
                'quickwp_sync_item' => $this->toolSyncItem($args),
                default => ['ok' => false, 'error' => "Unknown tool: {$name}"],
            };
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'error' => $e->getMessage()];
        }

        $isError = empty($result['ok']);

        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => $this->encodeJson($result),
                    ],
                ],
                'isError' => $isError,
            ],
        ];
    }

    private function createQuickWP(string $siteKey = ''): QuickWP
    {
        $loader = new ConfigLoader($this->baseDir);
        if ($siteKey === '') {
            $siteKey = $loader->getDefaultSiteKey();
        }
        return new QuickWP($loader->createSiteConfig($siteKey), $this->client);
    }

    /**
     * @return array<string, mixed>
     */
    private function toolListSites(): array
    {
        $loader = new ConfigLoader($this->baseDir);
        $default = $loader->getDefaultSiteKey();
        $sanitized = [];

        foreach ($loader->getSites() as $key => $site) {
            $sanitized[$key] = [
                'label' => (string) ($site['label'] ?? $key),
                'posts_endpoint' => (string) ($site['posts_endpoint'] ?? ''),
                'is_default' => $key === $default,
            ];
        }

        return [
            'ok' => true,
            'default_site' => $default,
            'sites' => $sanitized,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolHealthCheck(array $args): array
    {
        $site = (string) ($args['site'] ?? '');
        return $this->createQuickWP($site)->health()->check();
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolListPosts(array $args): array
    {
        $site = (string) ($args['site'] ?? '');
        $type = (string) ($args['type'] ?? 'post');
        $qwp = $this->createQuickWP($site);
        $service = $type === 'page' ? $qwp->pages() : $qwp->posts();

        $params = [
            'status' => (string) ($args['status'] ?? 'any'),
            'per_page' => max(1, min(100, (int) ($args['per_page'] ?? 10))),
            '_fields' => 'id,title,status,date,slug,link',
        ];
        if (!empty($args['search'])) {
            $params['search'] = (string) $args['search'];
        }

        $res = $service->list($params);
        if (!QuickWP::isSuccess($res)) {
            return ['ok' => false, 'error' => QuickWP::getError($res)];
        }

        return ['ok' => true, 'items' => is_array($res['json']) ? $res['json'] : []];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolGetPost(array $args): array
    {
        $id = (int) ($args['id'] ?? 0);
        if ($id <= 0) {
            return ['ok' => false, 'error' => 'Invalid post/page ID.'];
        }

        $qwp = $this->createQuickWP((string) ($args['site'] ?? ''));
        $service = (($args['type'] ?? 'post') === 'page') ? $qwp->pages() : $qwp->posts();
        $res = $service->get($id);

        if (!QuickWP::isSuccess($res)) {
            return ['ok' => false, 'error' => QuickWP::getError($res)];
        }

        return ['ok' => true, 'item' => $res['json']];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolCreatePost(array $args): array
    {
        $site = (string) ($args['site'] ?? '');
        $type = (string) ($args['type'] ?? 'post');
        $title = trim((string) ($args['title'] ?? ''));

        $content = (string) ($args['content'] ?? '');
        if ($content === '' && !empty($args['markdown'])) {
            $content = MarkdownParser::toHtml((string) $args['markdown']);
        }

        if ($title === '' || trim($content) === '') {
            return ['ok' => false, 'error' => 'Both title and content (or markdown) are required.'];
        }

        $status = (string) ($args['status'] ?? 'draft');
        $payload = [
            'title' => $title,
            'content' => $content,
            'status' => $status,
        ];

        foreach (['excerpt', 'slug', 'date', 'featured_media', 'template', 'categories', 'tags', 'meta', 'acf'] as $field) {
            if (array_key_exists($field, $args) && $args[$field] !== null) {
                $payload[$field] = $args[$field];
            }
        }

        $qwp = $this->createQuickWP($site);
        $service = $type === 'page' ? $qwp->pages() : $qwp->posts();
        $res = $service->create($payload);

        if (!QuickWP::isSuccess($res)) {
            return ['ok' => false, 'error' => QuickWP::getError($res)];
        }

        $id = QuickWP::getId($res);
        $link = QuickWP::getLink($res);

        if ($status === 'publish') {
            $qwp->webhooks()->dispatch($type . '.published', [
                'id' => $id,
                'title' => $title,
                'link' => $link,
                'site' => $site,
                'source' => 'mcp',
            ]);
        }

        return [
            'ok' => true,
            'id' => $id,
            'status' => $status,
            'link' => $link,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolUpdatePost(array $args): array
    {
        $id = (int) ($args['id'] ?? 0);
        if ($id <= 0) {
            return ['ok' => false, 'error' => 'Invalid post/page ID.'];
        }

        $payload = [];
        if (!empty($args['markdown']) && !isset($args['content'])) {
            $payload['content'] = MarkdownParser::toHtml((string) $args['markdown']);
        }

        foreach (['title', 'content', 'excerpt', 'status', 'slug', 'date', 'featured_media', 'template', 'categories', 'tags', 'meta', 'acf'] as $field) {
            if (array_key_exists($field, $args) && $args[$field] !== null) {
                $payload[$field] = $args[$field];
            }
        }

        $qwp = $this->createQuickWP((string) ($args['site'] ?? ''));
        $service = (($args['type'] ?? 'post') === 'page') ? $qwp->pages() : $qwp->posts();
        $res = $service->update($id, $payload);

        if (!QuickWP::isSuccess($res)) {
            return ['ok' => false, 'error' => QuickWP::getError($res)];
        }

        return [
            'ok' => true,
            'id' => QuickWP::getId($res) ?? $id,
            'link' => QuickWP::getLink($res),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolListTaxonomies(array $args): array
    {
        $qwp = $this->createQuickWP((string) ($args['site'] ?? ''));
        $cats = $qwp->taxonomy()->listCategories(['per_page' => 100, '_fields' => 'id,name,slug,count']);
        $tags = $qwp->taxonomy()->listTags(['per_page' => 100, '_fields' => 'id,name,slug,count']);

        return [
            'ok' => QuickWP::isSuccess($cats) || QuickWP::isSuccess($tags),
            'categories' => QuickWP::isSuccess($cats) && is_array($cats['json']) ? $cats['json'] : [],
            'tags' => QuickWP::isSuccess($tags) && is_array($tags['json']) ? $tags['json'] : [],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolUploadMedia(array $args): array
    {
        $filePath = (string) ($args['file_path'] ?? '');
        if ($filePath === '') {
            return ['ok' => false, 'error' => 'file_path is required.'];
        }

        $data = [];
        if (!empty($args['title'])) $data['title'] = (string) $args['title'];
        if (!empty($args['alt_text'])) $data['alt_text'] = (string) $args['alt_text'];

        $qwp = $this->createQuickWP((string) ($args['site'] ?? ''));
        $res = $qwp->media()->uploadFromPath($filePath, $data);

        if (!QuickWP::isSuccess($res)) {
            return ['ok' => false, 'error' => QuickWP::getError($res)];
        }

        $mediaId = QuickWP::getId($res);
        if (!empty($args['featured_for_post_id']) && $mediaId !== null) {
            $qwp->media()->setFeaturedImage((int) $args['featured_for_post_id'], $mediaId);
        }

        return [
            'ok' => true,
            'id' => $mediaId,
            'url' => QuickWP::getLink($res),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolListComments(array $args): array
    {
        $qwp = $this->createQuickWP((string) ($args['site'] ?? ''));
        $res = $qwp->comments()->list([
            'status' => (string) ($args['status'] ?? 'hold'),
            'per_page' => max(1, min(100, (int) ($args['per_page'] ?? 20))),
        ]);

        if (!QuickWP::isSuccess($res)) {
            return ['ok' => false, 'error' => QuickWP::getError($res)];
        }

        return ['ok' => true, 'comments' => is_array($res['json']) ? $res['json'] : []];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolModerateComment(array $args): array
    {
        $id = (int) ($args['id'] ?? 0);
        $action = (string) ($args['action'] ?? '');
        if ($id <= 0) {
            return ['ok' => false, 'error' => 'Invalid comment ID.'];
        }

        $qwp = $this->createQuickWP((string) ($args['site'] ?? ''));
        $res = match ($action) {
            'approve' => $qwp->comments()->approve($id),
            'unapprove' => $qwp->comments()->unapprove($id),
            'spam' => $qwp->comments()->spam($id),
            'delete' => $qwp->comments()->delete($id, false),
            default => null,
        };

        if ($res === null) {
            return ['ok' => false, 'error' => "Invalid action: {$action}"];
        }

        if (!QuickWP::isSuccess($res)) {
            return ['ok' => false, 'error' => QuickWP::getError($res)];
        }

        return ['ok' => true, 'id' => $id, 'action' => $action];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolSyncItem(array $args): array
    {
        $from = (string) ($args['from'] ?? '');
        $to = (string) ($args['to'] ?? '');
        $id = (int) ($args['id'] ?? 0);
        if ($from === '' || $to === '' || $id <= 0) {
            return ['ok' => false, 'error' => 'from, to, and id are required.'];
        }

        $sync = new SyncService();
        $res = $sync->syncItem(
            $this->createQuickWP($from),
            $this->createQuickWP($to),
            (string) ($args['type'] ?? 'post'),
            $id,
            [
                'status' => (string) ($args['status'] ?? 'draft'),
                'target_id' => (int) ($args['target_id'] ?? 0),
            ]
        );

        if (!QuickWP::isSuccess($res)) {
            return ['ok' => false, 'error' => QuickWP::getError($res)];
        }

        return [
            'ok' => true,
            'source_id' => $id,
            'target_id' => QuickWP::getId($res),
            'link' => QuickWP::getLink($res),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encodeJson(array $data): string
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded !== false ? $encoded : '{}';
    }
}
