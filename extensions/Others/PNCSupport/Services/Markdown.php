<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use Illuminate\Support\Str;

/**
 * Safe rendering of ticket text: raw HTML is stripped, unsafe links are dropped,
 * external links get rel="noopener noreferrer nofollow".
 */
final class Markdown
{
    public static function render(?string $text): string
    {
        $html = Str::markdown((string) $text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);

        return preg_replace('/<a href=/i', '<a target="_blank" rel="noopener noreferrer nofollow ugc" href=', $html) ?? $html;
    }
}
