<?php

namespace App\Support;

use App\Support\Markdown\ImagesAsAltText;
use Illuminate\Support\Str;

/**
 * Markdown written in the panel, turned into HTML that is safe to print
 * with {!! !!}: any HTML in the text is stripped, unsafe links (javascript:,
 * data:…) are dropped, images become their alternative text (they would
 * load content from a third party without a click), and every line break
 * is kept, because these texts are written one line per line.
 */
final class SafeMarkdown
{
    public static function toHtml(?string $markdown): string
    {
        return (string) Str::markdown((string) $markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ], [new ImagesAsAltText]);
    }
}
