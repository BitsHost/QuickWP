<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Content\MarkdownParser;

class MarkdownParserTest extends TestCase
{
    public function testParsesFrontmatterAndConvertsMarkdownToHtml(): void
    {
        $raw = <<<'MD'
---
title: "QuickWP v3.0 Launch"
slug: quickwp-v3-launch
status: draft
sticky: true
categories: [1, 4]
---

# Welcome

This is **bold** and *italic* with `inline` code and a [link](https://example.com).

## Features

- First item
- Second item

> Great quote

```php
echo "hi";
```
MD;

        $doc = MarkdownParser::parseDocument($raw);

        $this->assertSame('QuickWP v3.0 Launch', $doc['meta']['title']);
        $this->assertSame('quickwp-v3-launch', $doc['meta']['slug']);
        $this->assertSame('draft', $doc['meta']['status']);
        $this->assertTrue($doc['meta']['sticky']);
        $this->assertSame([1, 4], $doc['meta']['categories']);

        $html = $doc['html'];
        $this->assertStringContainsString('<h1>Welcome</h1>', $html);
        $this->assertStringContainsString('<strong>bold</strong>', $html);
        $this->assertStringContainsString('<em>italic</em>', $html);
        $this->assertStringContainsString('<code>inline</code>', $html);
        $this->assertStringContainsString('<a href="https://example.com">link</a>', $html);
        $this->assertStringContainsString('<ul>', $html);
        $this->assertStringContainsString('<li>First item</li>', $html);
        $this->assertStringContainsString('<blockquote><p>Great quote</p></blockquote>', $html);
        $this->assertStringContainsString('<pre><code>echo &quot;hi&quot;;</code></pre>', $html);
    }

    public function testParsesMarkdownWithoutFrontmatter(): void
    {
        $doc = MarkdownParser::parseDocument("Simple paragraph.\n\n1. One\n2. Two");

        $this->assertSame([], $doc['meta']);
        $this->assertStringContainsString('<p>Simple paragraph.</p>', $doc['html']);
        $this->assertStringContainsString('<ol>', $doc['html']);
        $this->assertStringContainsString('<li>One</li>', $doc['html']);
    }
}
