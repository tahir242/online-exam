<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Server-side sanitising of rich text produced by the question editor (TipTap) and by imports.
 *
 * Only the formatting the editor offers is kept (headings, emphasis, lists, tables, sub/superscript,
 * links, images). Scripts, event handlers, inline styles and foreign images are removed, so stored
 * content can be rendered with {!! !!} / x-html safely. Mathematical expressions are stored as
 * LaTeX text between \( … \) or \[ … \] and rendered with KaTeX in the browser.
 */
final class RichText
{
    private static ?HtmlSanitizer $sanitizer = null;

    private const ELEMENTS = [
        'p' => [], 'br' => [], 'hr' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'sub' => [], 'sup' => [], 'code' => [], 'pre' => [], 'blockquote' => [], 'span' => [],
        'h2' => [], 'h3' => [], 'h4' => [],
        'ul' => [], 'ol' => ['start', 'reversed'], 'li' => [],
        'figure' => ['class'], 'figcaption' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [], 'caption' => [],
        'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'],
        'a' => ['href', 'title'],
        'img' => ['src', 'alt', 'width', 'height'],
    ];

    public static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer) {
            return self::$sanitizer;
        }
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks()
            // Images may only come from this application's own media endpoint (relative URLs).
            ->allowMediaSchemes([])
            ->allowRelativeMedias()
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank')
            ->withMaxInputLength(500_000);
        foreach (self::ELEMENTS as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        return self::$sanitizer = new HtmlSanitizer($config);
    }

    /** Sanitise editor HTML. Returns null for empty content. */
    public static function clean(?string $html): ?string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return null;
        }
        // Plain text (e.g. from an Excel import) is wrapped into paragraphs.
        if (! preg_match('/<[a-z][\s\S]*>/i', $html)) {
            $html = self::fromPlainText($html);
        }
        $clean = self::sanitizer()->sanitize($html);
        // Images whose src is not our media route are dropped.
        $clean = preg_replace('#<img(?![^>]*src="/media/)[^>]*>#i', '', $clean);

        return self::isBlank($clean) ? null : $clean;
    }

    /** Plain text as HTML paragraphs. Everything is escaped, so "a<b" stays text. */
    public static function fromPlainText(?string $text): string
    {
        return collect(preg_split('/\R{2,}/', trim((string) $text)))
            ->map(fn ($p) => '<p>'.nl2br(e(trim($p)), false).'</p>')->implode('');
    }

    /** True when the HTML contains no text and no image/table. */
    public static function isBlank(?string $html): bool
    {
        $html = (string) $html;
        if (preg_match('/<(img|table)\b/i', $html)) {
            return false;
        }

        return trim(html_entity_decode(strip_tags($html)), " \t\n\r\0\x0B\xC2\xA0") === '';
    }

    /** Plain text for spreadsheets and comparisons. */
    public static function toText(?string $html): string
    {
        $html = preg_replace(['#</(p|h[2-4]|li|tr|blockquote|pre)>#i', '#<br\s*/?>#i'], ["\n", "\n"], (string) $html);

        return trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }
}
