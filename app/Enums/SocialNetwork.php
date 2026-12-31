<?php

namespace App\Enums;

/**
 * Social networks an advisor profile may link to. A link must be https and
 * point to the network's own site, so a profile never links elsewhere.
 */
enum SocialNetwork: string
{
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case TikTok = 'tiktok';
    case LinkedIn = 'linkedin';
    case YouTube = 'youtube';
    case X = 'x';

    /**
     * Brand names: not translated.
     */
    public function label(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::TikTok => 'TikTok',
            self::LinkedIn => 'LinkedIn',
            self::YouTube => 'YouTube',
            self::X => 'X',
        };
    }

    /**
     * @return list<string>
     */
    public function hosts(): array
    {
        return match ($this) {
            self::Facebook => ['facebook.com', 'www.facebook.com', 'm.facebook.com'],
            self::Instagram => ['instagram.com', 'www.instagram.com'],
            self::TikTok => ['tiktok.com', 'www.tiktok.com'],
            self::LinkedIn => ['linkedin.com', 'www.linkedin.com', 'co.linkedin.com'],
            self::YouTube => ['youtube.com', 'www.youtube.com', 'm.youtube.com'],
            self::X => ['x.com', 'www.x.com', 'twitter.com', 'www.twitter.com'],
        };
    }

    /**
     * An https link to a page of this network, with a path beyond the home
     * page.
     */
    public function accepts(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port'])
            && in_array(strtolower($parts['host'] ?? ''), $this->hosts(), true)
            && trim($parts['path'] ?? '', '/') !== '';
    }
}
