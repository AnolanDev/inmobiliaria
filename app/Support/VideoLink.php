<?php

namespace App\Support;

/**
 * A YouTube or Vimeo video, kept as provider + id (never the pasted URL).
 * Embeds use youtube-nocookie.com and Vimeo's "do not track" flag, and the
 * pages load them only after a click.
 */
final readonly class VideoLink
{
    public const YOUTUBE = 'youtube';

    public const VIMEO = 'vimeo';

    private const YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];

    private const VIMEO_HOSTS = ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'];

    /**
     * @param  string  $id  YouTube: 11 characters. Vimeo: the number, plus
     *                      "/hash" for unlisted videos.
     */
    public function __construct(public string $provider, public string $id) {}

    /**
     * The video a pasted URL points to, or null when it is not a YouTube or
     * Vimeo video URL (other sites, look-alike domains, other schemes).
     */
    public static function parse(string $url): ?self
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';

        if ($host === 'youtu.be') {
            return self::youtube(ltrim($path, '/'));
        }

        if (in_array($host, self::YOUTUBE_HOSTS, true)) {
            if ($path === '/watch') {
                parse_str($parts['query'] ?? '', $query);

                return self::youtube(is_string($query['v'] ?? null) ? $query['v'] : '');
            }

            if (preg_match('#^/(?:shorts|embed|live)/([^/]+)/?$#', $path, $matches) === 1) {
                return self::youtube($matches[1]);
            }

            return null;
        }

        if (in_array($host, self::VIMEO_HOSTS, true)
            && preg_match('#^/(?:video/)?(\d{1,12})(?:/([0-9a-f]{6,16}))?/?$#', $path, $matches) === 1) {
            return new self(self::VIMEO, isset($matches[2]) ? $matches[1].'/'.$matches[2] : $matches[1]);
        }

        return null;
    }

    /**
     * Player URL for the iframe, loaded only after the visitor clicks.
     */
    public function embedUrl(): string
    {
        if ($this->provider === self::YOUTUBE) {
            return 'https://www.youtube-nocookie.com/embed/'.$this->id.'?autoplay=1&rel=0';
        }

        [$number, $hash] = array_pad(explode('/', $this->id, 2), 2, null);

        return 'https://player.vimeo.com/video/'.$number.'?autoplay=1&dnt=1'.($hash === null ? '' : '&h='.$hash);
    }

    /**
     * Link to the video on its own site.
     */
    public function watchUrl(): string
    {
        return $this->provider === self::YOUTUBE
            ? 'https://www.youtube.com/watch?v='.$this->id
            : 'https://vimeo.com/'.$this->id;
    }

    private static function youtube(string $id): ?self
    {
        return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1 ? new self(self::YOUTUBE, $id) : null;
    }
}
