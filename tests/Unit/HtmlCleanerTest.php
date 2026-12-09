<?php

namespace Tests\Unit;

use App\Support\HtmlCleaner;
use PHPUnit\Framework\TestCase;

class HtmlCleanerTest extends TestCase
{
    public function test_decode_entities_handles_double_encoding(): void
    {
        $this->assertSame('Save 10% & More', HtmlCleaner::decodeEntities('Save 10% &amp; More'));
        $this->assertSame('Save 10% & More', HtmlCleaner::decodeEntities('Save 10% &amp;amp; More'));
    }

    public function test_normalize_plain_text_decodes_and_trims(): void
    {
        $this->assertSame('Bed Bath & Beyond', HtmlCleaner::normalizePlainText('  Bed Bath &amp; Beyond  '));
    }

    public function test_keeps_existing_anchor_rel_from_incoming_html(): void
    {
        $html = '<p><a href="https://example.com/deal" rel="sponsored nofollow" target="_blank">Shop</a></p>';

        $clean = HtmlCleaner::clean($html);

        $this->assertNotNull($clean);
        $this->assertStringContainsString('rel="sponsored nofollow"', $clean);
        $this->assertStringNotContainsString('noopener noreferrer', $clean);
    }

    public function test_sets_noopener_when_anchor_has_no_rel(): void
    {
        $clean = HtmlCleaner::clean('<p><a href="https://example.com/deal">Shop</a></p>');

        $this->assertNotNull($clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
    }
}
