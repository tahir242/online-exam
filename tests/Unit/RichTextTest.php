<?php

namespace Tests\Unit;

use App\Support\RichText;
use PHPUnit\Framework\TestCase;

class RichTextTest extends TestCase
{
    public function test_empty_content_becomes_null(): void
    {
        $this->assertNull(RichText::clean(null));
        $this->assertNull(RichText::clean('   '));
        $this->assertNull(RichText::clean('<p>&nbsp;</p>'));
    }

    public function test_scripts_and_event_handlers_are_removed(): void
    {
        $clean = RichText::clean('<p onclick="steal()">Hi<script>alert(1)</script></p>');

        $this->assertStringNotContainsString('script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringContainsString('Hi', $clean);
    }

    public function test_only_local_media_images_are_kept(): void
    {
        $this->assertStringContainsString('src="/media/', RichText::clean('<p>a</p><img src="/media/abc.png" alt="x">'));
        $this->assertStringNotContainsString('<img', RichText::clean('<p>a</p><img src="https://evil.test/x.png">'));
    }

    public function test_links_are_forced_to_open_safely(): void
    {
        $clean = RichText::clean('<p><a href="https://example.org">link</a></p>');

        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $clean);
        $this->assertStringContainsString('target="_blank"', $clean);
        $this->assertStringNotContainsString('javascript:', RichText::clean('<p><a href="javascript:alert(1)">x</a></p>'));
    }

    public function test_plain_text_is_wrapped_in_paragraphs_and_escaped(): void
    {
        $this->assertSame('<p>1 &lt; 2 &amp; 3</p><p>Second</p>', RichText::clean("1 < 2 & 3\n\nSecond"));
    }

    public function test_formulae_are_kept_as_text(): void
    {
        $this->assertStringContainsString('\\(x^2\\)', RichText::clean('<p>Solve \\(x^2\\)</p>'));
    }

    public function test_to_text_flattens_html(): void
    {
        $this->assertSame("One\nTwo & three", RichText::toText('<p>One</p><p>Two &amp; three</p>'));
    }

    public function test_tables_and_images_are_not_blank(): void
    {
        $this->assertFalse(RichText::isBlank('<table><tr><td></td></tr></table>'));
        $this->assertTrue(RichText::isBlank('<p> </p>'));
    }
}
