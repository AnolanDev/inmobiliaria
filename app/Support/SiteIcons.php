<?php

namespace App\Support;

use App\Models\SiteSetting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The site's favicon PNGs (sizes in media.icons): made from an uploaded
 * square icon or from the logo, stored under a new random token each time
 * so browsers never keep an old one.
 */
final class SiteIcons
{
    public function __construct(private PhotoProcessor $photoProcessor) {}

    /**
     * Makes and stores the icons of an image file; returns their token.
     *
     * @throws InvalidPhoto
     */
    public function store(string $sourcePath): string
    {
        $icons = $this->photoProcessor->squareIcons($sourcePath, self::sizes(), self::opaqueSizes());
        $token = Str::random(40);

        foreach ($icons as $size => $bytes) {
            $this->disk()->put(SiteSetting::iconPath($token, $size), $bytes);
        }

        return $token;
    }

    /**
     * Makes the icons from the logo already stored on the media disk.
     *
     * @throws InvalidPhoto
     */
    public function storeFromLogo(string $logoPath): string
    {
        $temporary = (string) tempnam(sys_get_temp_dir(), 'site-logo');

        try {
            file_put_contents($temporary, (string) $this->disk()->get($logoPath));

            return $this->store($temporary);
        } finally {
            @unlink($temporary);
        }
    }

    public function delete(?string $token): void
    {
        if ($token === null) {
            return;
        }

        $this->disk()->delete(array_map(fn (int $size): string => SiteSetting::iconPath($token, $size), self::sizes()));
    }

    /**
     * @return list<int>
     */
    public static function sizes(): array
    {
        return array_values(array_map(intval(...), config()->array('media.icons.sizes')));
    }

    /**
     * @return list<int>
     */
    private static function opaqueSizes(): array
    {
        return array_values(array_map(intval(...), config()->array('media.icons.opaque_sizes')));
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('media.disk'));
    }
}
