<?php

namespace App\Support;

/** Restricts admin-supplied custom CSS to plain declarations (no HTML, imports, URLs or script expressions). */
final class CssSanitizer
{
    public static function clean(?string $css): string
    {
        $css = (string) $css;
        $css = str_replace(['<', '>'], '', $css);
        $css = preg_replace('/@import[^;]*;?/i', '', $css);
        $css = preg_replace('/url\s*\([^)]*\)/i', 'none', $css);
        $css = preg_replace('/expression\s*\(|javascript:|behavior\s*:|-moz-binding/i', '', $css);

        return mb_substr($css, 0, 20000);
    }
}
