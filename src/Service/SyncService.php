<?php

namespace QuickWP\Service;

use QuickWP\QuickWP;

/**
 * Service for syncing posts or pages between two configured WordPress sites
 * (e.g., staging -> production).
 */
class SyncService
{
    /**
     * Copy or update a post/page from a source QuickWP site to a target QuickWP site.
     *
     * @param QuickWP $source Source site instance
     * @param QuickWP $target Target site instance
     * @param string $type 'post' or 'page'
     * @param int $sourceId Item ID on source site
     * @param array<string, mixed> $options Optional overrides: status (default 'draft'), target_id (int)
     * @return array<string, mixed> Target create/update response
     */
    public function syncItem(QuickWP $source, QuickWP $target, string $type, int $sourceId, array $options = []): array
    {
        $sourceService = $type === 'page' ? $source->pages() : $source->posts();
        $targetService = $type === 'page' ? $target->pages() : $target->posts();

        $fetched = $sourceService->get($sourceId);
        if (!QuickWP::isSuccess($fetched) || !is_array($fetched['json'])) {
            return [
                'ok' => false,
                'http_code' => $fetched['http_code'] ?? 0,
                'curl_error' => 'Failed to fetch source item #' . $sourceId . ': ' . QuickWP::getError($fetched),
                'raw_body' => null,
                'info' => null,
                'json' => null,
                'headers' => [],
            ];
        }

        $item = $fetched['json'];

        $title = is_array($item['title'] ?? null)
            ? (string) ($item['title']['raw'] ?? $item['title']['rendered'] ?? '')
            : (string) ($item['title'] ?? '');
        $content = is_array($item['content'] ?? null)
            ? (string) ($item['content']['raw'] ?? $item['content']['rendered'] ?? '')
            : (string) ($item['content'] ?? '');
        $excerpt = is_array($item['excerpt'] ?? null)
            ? (string) ($item['excerpt']['raw'] ?? $item['excerpt']['rendered'] ?? '')
            : (string) ($item['excerpt'] ?? '');

        $status = isset($options['status']) && is_string($options['status']) && $options['status'] !== ''
            ? $options['status']
            : 'draft';

        $payload = [
            'title' => html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8'),
            'content' => $content,
            'status' => $status,
        ];

        if ($excerpt !== '') {
            $payload['excerpt'] = $excerpt;
        }
        if (!empty($item['slug'])) {
            $payload['slug'] = (string) $item['slug'];
        }
        if (!empty($item['template'])) {
            $payload['template'] = (string) $item['template'];
        }
        if ($type === 'page' && isset($item['menu_order'])) {
            $payload['menu_order'] = (int) $item['menu_order'];
        }

        $targetId = isset($options['target_id']) ? (int) $options['target_id'] : 0;

        $result = $targetId > 0
            ? $targetService->update($targetId, $payload)
            : $targetService->create($payload);

        if (QuickWP::isSuccess($result) && $status === 'publish') {
            $target->webhooks()->dispatch($type . '.published', [
                'id' => QuickWP::getId($result),
                'title' => $payload['title'],
                'link' => QuickWP::getLink($result),
                'source_id' => $sourceId,
                'synced' => true,
            ]);
        }

        return $result;
    }
}
