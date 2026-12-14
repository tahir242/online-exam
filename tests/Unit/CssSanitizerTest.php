<?php

namespace Tests\Unit;

use App\Support\CssSanitizer;
use PHPUnit\Framework\TestCase;

class CssSanitizerTest extends TestCase
{
    public function test_plain_declarations_are_kept(): void
    {
        $css = '.header { color: #123456; font-weight: 600; }';

        $this->assertSame($css, CssSanitizer::clean($css));
    }

    public function test_html_is_stripped_so_style_tags_cannot_be_closed(): void
    {
        $this->assertStringNotContainsString('<', CssSanitizer::clean('</style><script>alert(1)</script>'));
    }

    public function test_imports_and_urls_are_removed(): void
    {
        $clean = CssSanitizer::clean('@import url("https://evil.test/x.css"); body { background: url(https://evil.test/x.png); }');

        $this->assertStringNotContainsStringIgnoringCase('@import', $clean);
        $this->assertStringNotContainsStringIgnoringCase('evil.test', $clean);
        $this->assertStringContainsString('background: none', $clean);
    }

    public function test_script_expressions_are_removed(): void
    {
        $clean = CssSanitizer::clean('a { width: expression(alert(1)); behavior: url(x.htc); b: javascript:alert(1) }');

        $this->assertStringNotContainsStringIgnoringCase('expression(', $clean);
        $this->assertStringNotContainsStringIgnoringCase('behavior:', $clean);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $clean);
    }

    public function test_null_and_overlong_input(): void
    {
        $this->assertSame('', CssSanitizer::clean(null));
        $this->assertSame(20000, mb_strlen(CssSanitizer::clean(str_repeat('a', 30000))));
    }
}
