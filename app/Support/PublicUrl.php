<?php

namespace App\Support;

/**
 * The address search engines and social networks should keep: the path of
 * a URL under APP_URL, never under the host the request came through (an
 * alias, www or not, cPanel's temporary address). Query and fragment go:
 * canonical addresses have none. Used by the canonical link, og:url, the
 * sitemap and robots.txt.
 */
final class PublicUrl
{
    public static function of(string $url): string
    {
        $root = rtrim(config()->string('app.url'), '/');
        $path = (string) parse_url($url, PHP_URL_PATH);

        return $path === '' || $path === '/' ? $root : $root.'/'.ltrim($path, '/');
    }
}
