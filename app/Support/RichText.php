<?php

namespace App\Support;

use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Everything written in the rich text editor passes through here before it is saved or shown. */
class RichText
{
    public static function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowRelativeLinks()
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeMedias()
            ->allowMediaSchemes(['https'])
            ->allowAttribute('style', '*')
            ->withAttributeSanitizer(new SafeStyle())
            // The default of 20,000 characters would cut a long article short.
            ->withMaxInputLength(1_000_000);

        return trim((new HtmlSanitizer($config))->sanitizeFor('body', $html));
    }

    /** HTML for a saved text. Older items are Markdown. */
    public static function render(?string $body, ?string $format = 'markdown'): string
    {
        return $format === 'html' ? self::clean((string) $body) : Str::markdown((string) $body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public static function plain(string $html): string
    {
        // Keep the address of each link, and break lines where the page would.
        $html = preg_replace('#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html);
        $html = preg_replace('#<img\b[^>]*alt="([^"]+)"[^>]*>#i', '[$1]', $html);
        $html = preg_replace('#<li\b[^>]*>#i', '- ', $html);
        $html = preg_replace('#<(br|/p|/h[1-6]|/li|/tr|/div|/blockquote|hr)\b[^>]*>#i', "$0\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\u{a0}", ' ', $text)));
    }

    /** True when there is something to read or look at. */
    public static function filled(string $html): bool
    {
        return trim(self::plain($html)) !== '' || str_contains($html, '<img');
    }
}
