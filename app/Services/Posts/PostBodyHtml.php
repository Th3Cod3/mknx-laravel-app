<?php

namespace App\Services\Posts;

use Illuminate\Support\Str;

final class PostBodyHtml
{
    public static function render(string $body, bool $markdown): string
    {
        if (!$markdown) {
            return '<p class="post-plain-body">' . e($body) . '</p>';
        }

        return Str::markdown($body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'max_delimiters_per_line' => 1000,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }

    public static function excerpt(string $body, bool $markdown): string
    {
        $text = $markdown ? html_entity_decode(strip_tags(self::render($body, true)), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $body;

        return Str::limit(Str::squish($text), 180, preserveWords: true);
    }
}
