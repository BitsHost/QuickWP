<?php

namespace QuickWP\Content;

/**
 * Lightweight zero-dependency Frontmatter + Markdown to HTML converter
 * for CLI publishing and content export/import workflows.
 */
class MarkdownParser
{
    /**
     * Parse a Markdown document with optional YAML-style frontmatter (--- ... ---).
     *
     * @return array{meta: array<string, mixed>, markdown: string, html: string}
     */
    public static function parseDocument(string $raw): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $raw);
        $meta = [];
        $body = $normalized;

        if (preg_match('/\A---\n(.*?)\n---\n?(.*)\z/s', $normalized, $matches) === 1) {
            $meta = self::parseFrontmatter($matches[1]);
            $body = ltrim($matches[2], "\n");
        }

        return [
            'meta' => $meta,
            'markdown' => $body,
            'html' => self::toHtml($body),
        ];
    }

    /**
     * Parse simple YAML-style key: value frontmatter lines.
     *
     * @return array<string, mixed>
     */
    public static function parseFrontmatter(string $block): array
    {
        $meta = [];
        foreach (explode("\n", $block) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $pos));
            $val = trim(substr($line, $pos + 1));

            if ($key === '') {
                continue;
            }

            $meta[$key] = self::parseScalar($val);
        }

        return $meta;
    }

    /**
     * Convert Markdown text to clean WordPress-ready HTML.
     */
    public static function toHtml(string $markdown): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($markdown));
        if ($text === '') {
            return '';
        }

        $lines = explode("\n", $text);
        $html = [];
        $inCode = false;
        /** @var array<int, string> $codeLines */
        $codeLines = [];
        /** @var 'ul'|'ol'|null $listType */
        $listType = null;
        /** @var array<int, string> $paragraph */
        $paragraph = [];

        $flushParagraph = static function () use (&$paragraph, &$html): void {
            if (count($paragraph) > 0) {
                $html[] = '<p>' . self::parseInline(implode(' ', $paragraph)) . '</p>';
                $paragraph = [];
            }
        };

        $closeList = static function () use (&$listType, &$html): void {
            if (is_string($listType)) {
                $html[] = '</' . $listType . '>';
                $listType = null;
            }
        };

        foreach ($lines as $line) {
            if (preg_match('/^```/', $line) === 1) {
                if ($inCode) {
                    $html[] = '<pre><code>' . htmlspecialchars(implode("\n", $codeLines), ENT_QUOTES, 'UTF-8') . '</code></pre>';
                    $codeLines = [];
                    $inCode = false;
                } else {
                    $flushParagraph();
                    $closeList();
                    $inCode = true;
                }
                continue;
            }

            if ($inCode) {
                $codeLines[] = $line;
                continue;
            }

            $trimmed = trim($line);

            if ($trimmed === '') {
                $flushParagraph();
                $closeList();
                continue;
            }

            // Horizontal rule
            if (preg_match('/^(-{3,}|\*{3,}|_{3,})$/', $trimmed) === 1) {
                $flushParagraph();
                $closeList();
                $html[] = '<hr />';
                continue;
            }

            // Headings (# to ####)
            if (preg_match('/^(#{1,4})\s+(.+)$/', $trimmed, $m) === 1) {
                $flushParagraph();
                $closeList();
                $level = strlen($m[1]);
                $html[] = sprintf('<h%d>%s</h%d>', $level, self::parseInline($m[2]), $level);
                continue;
            }

            // Blockquote
            if (preg_match('/^>\s?(.*)$/', $trimmed, $m) === 1) {
                $flushParagraph();
                $closeList();
                $html[] = '<blockquote><p>' . self::parseInline($m[1]) . '</p></blockquote>';
                continue;
            }

            // Unordered list
            if (preg_match('/^[-*+]\s+(.+)$/', $trimmed, $m) === 1) {
                $flushParagraph();
                if ($listType !== 'ul') {
                    $closeList();
                    $html[] = '<ul>';
                    $listType = 'ul';
                }
                $html[] = '<li>' . self::parseInline($m[1]) . '</li>';
                continue;
            }

            // Ordered list
            if (preg_match('/^\d+\.\s+(.+)$/', $trimmed, $m) === 1) {
                $flushParagraph();
                if ($listType !== 'ol') {
                    $closeList();
                    $html[] = '<ol>';
                    $listType = 'ol';
                }
                $html[] = '<li>' . self::parseInline($m[1]) . '</li>';
                continue;
            }

            $closeList();
            $paragraph[] = $trimmed;
        }

        if ($inCode && !empty($codeLines)) {
            $html[] = '<pre><code>' . htmlspecialchars(implode("\n", $codeLines), ENT_QUOTES, 'UTF-8') . '</code></pre>';
        }
        $flushParagraph();
        $closeList();

        return implode("\n", $html);
    }

    /**
     * Format inline Markdown elements (code, images, links, bold, italic).
     */
    private static function parseInline(string $text): string
    {
        // Inline code
        $text = preg_replace_callback('/`([^`]+)`/', static function (array $m): string {
            return '<code>' . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '</code>';
        }, $text) ?? $text;

        // Images ![alt](url)
        $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)]+)\)/', static function (array $m): string {
            $alt = htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8');
            $url = htmlspecialchars($m[2], ENT_QUOTES, 'UTF-8');
            return '<img src="' . $url . '" alt="' . $alt . '" />';
        }, $text) ?? $text;

        // Links [label](url)
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', static function (array $m): string {
            $url = htmlspecialchars($m[2], ENT_QUOTES, 'UTF-8');
            return '<a href="' . $url . '">' . $m[1] . '</a>';
        }, $text) ?? $text;

        // Bold **text**
        $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text) ?? $text;

        // Italic *text*
        $text = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $text) ?? $text;

        return $text;
    }

    /**
     * Parse a frontmatter scalar or inline list value.
     *
     * @return mixed
     */
    private static function parseScalar(string $val)
    {
        if ($val === '') {
            return '';
        }

        // Inline array: [1, 2, 3] or ["a", "b"]
        if (str_starts_with($val, '[') && str_ends_with($val, ']')) {
            $inner = trim(substr($val, 1, -1));
            if ($inner === '') {
                return [];
            }
            $items = [];
            foreach (explode(',', $inner) as $part) {
                $items[] = self::parseScalar(trim($part));
            }
            return $items;
        }

        // Quoted strings
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"'))
            || (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            return substr($val, 1, -1);
        }

        $lower = strtolower($val);
        if ($lower === 'true') {
            return true;
        }
        if ($lower === 'false') {
            return false;
        }
        if (ctype_digit($val)) {
            return (int) $val;
        }

        return $val;
    }
}
