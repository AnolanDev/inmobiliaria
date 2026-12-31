<?php

namespace App\Support;

use Intervention\Image\Alignment;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\ImageException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * Turns an uploaded photo into WebP versions for the web. GD re-encodes the
 * pixels and writes no metadata, so EXIF and GPS data never reach the site.
 * Phone photos are turned upright first (needs the exif extension).
 */
final class PhotoProcessor
{
    /** Types GD can read; the content decides, not the extension. */
    private const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Logos and icons: formats that keep transparency. Never SVG. */
    private const TRANSPARENT_TYPES = ['image/png', 'image/webp'];

    private const HEIC_TYPES = ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'];

    /**
     * @param  list<int>  $widths  one output per width, largest first; never enlarged
     * @return list<array{bytes: string, width: int, height: int}> in the order of $widths
     *
     * @throws InvalidPhoto
     */
    public function process(string $path, array $widths): array
    {
        return $this->transform($path, function (ImageInterface $image) use ($widths): array {
            $outputs = [];

            foreach ($widths as $width) {
                $image->scaleDown(width: $width);
                $outputs[] = $this->encode($image);
            }

            return $outputs;
        });
    }

    /**
     * An advisor's portrait: $width × $height (4:5), or smaller in the same
     * proportion when the photo is smaller (never enlarged). The crop is
     * anchored at the top, not at the center, so a portrait keeps the head.
     *
     * @return array{bytes: string, width: int, height: int}
     *
     * @throws InvalidPhoto
     */
    public function processPortrait(string $path, int $width, int $height): array
    {
        return $this->transform($path, function (ImageInterface $image) use ($width, $height): array {
            $scale = min(1, $image->width() / $width, $image->height() / $height);

            return $this->encode($image->cover(
                max(1, (int) floor($width * $scale)),
                max(1, (int) floor($height * $scale)),
                Alignment::TOP,
            ));
        });
    }

    /**
     * The site's logo: a WebP with its transparency, at most $maxWidth wide
     * (never enlarged). Only PNG or WebP.
     *
     * @return array{bytes: string, width: int, height: int}
     *
     * @throws InvalidPhoto
     */
    public function processLogo(string $path, int $maxWidth): array
    {
        return $this->transform(
            $path,
            fn (ImageInterface $image): array => $this->encode($image->scaleDown(width: $maxWidth)),
            self::TRANSPARENT_TYPES,
        );
    }

    /**
     * Square PNG icons: the image fitted whole inside each square, on a
     * transparent background (white for the $opaqueSizes). Only PNG or WebP.
     *
     * @param  list<int>  $sizes
     * @param  list<int>  $opaqueSizes
     * @return array<int, string> PNG bytes by size
     *
     * @throws InvalidPhoto
     */
    public function squareIcons(string $path, array $sizes, array $opaqueSizes): array
    {
        return $this->transform($path, function (ImageInterface $image) use ($sizes, $opaqueSizes): array {
            $icons = [];

            foreach ($sizes as $size) {
                $icon = (clone $image)->contain($size, $size, 'rgba(0, 0, 0, 0)');

                if (in_array($size, $opaqueSizes, true)) {
                    $icon->fillTransparentAreas('ffffff');
                }

                $icons[$size] = (string) $icon->encode(new PngEncoder);
            }

            return $icons;
        }, self::TRANSPARENT_TYPES);
    }

    /**
     * Checks the file, decodes it upright and hands it to $transform.
     *
     * @template TResult
     *
     * @param  \Closure(ImageInterface): TResult  $transform
     * @param  list<string>  $acceptedTypes
     * @return TResult
     *
     * @throws InvalidPhoto
     */
    private function transform(string $path, \Closure $transform, array $acceptedTypes = self::ACCEPTED_TYPES): mixed
    {
        $this->inspect($path, $acceptedTypes);

        try {
            return $transform((new ImageManager(Driver::class, autoOrientation: true, decodeAnimation: false))->decodePath($path));
        } catch (ImageException) {
            throw new InvalidPhoto(__('The file is not a valid image.'));
        }
    }

    /**
     * The checks a photo passes before being decoded (real type, readable
     * size, megapixels), without decoding it: what a dry run can tell.
     *
     * @throws InvalidPhoto
     */
    public function ensureProcessable(string $path): void
    {
        $this->inspect($path, self::ACCEPTED_TYPES);
    }

    /**
     * @param  list<string>  $acceptedTypes
     *
     * @throws InvalidPhoto
     */
    private function inspect(string $path, array $acceptedTypes): void
    {
        $type = FileType::detect($path);

        if (in_array($type, self::HEIC_TYPES, true)) {
            throw new InvalidPhoto(__('HEIC photos (iPhone) are not supported. Convert the photo to JPG and upload it again.'));
        }

        if (! in_array($type, $acceptedTypes, true)) {
            throw new InvalidPhoto($acceptedTypes === self::TRANSPARENT_TYPES
                ? __('Only PNG or WebP images are accepted.')
                : __('Only JPG, PNG or WebP photos are accepted.'));
        }

        $size = @getimagesize($path);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new InvalidPhoto(__('The file is not a valid image.'));
        }

        // Checked before decoding: GD needs about 4 bytes per pixel, and
        // running out of memory cannot be caught.
        $maxMegapixels = config()->integer('media.photos.max_megapixels');

        if ($maxMegapixels * 1_000_000 < $size[0] * $size[1]) {
            throw new InvalidPhoto(__('The photo has more than :max megapixels. Reduce its size and upload it again.', ['max' => $maxMegapixels]));
        }
    }

    /**
     * @return array{bytes: string, width: int, height: int}
     */
    private function encode(ImageInterface $image): array
    {
        return [
            'bytes' => (string) $image->encode(new WebpEncoder(quality: config()->integer('media.photos.webp_quality'))),
            'width' => $image->width(),
            'height' => $image->height(),
        ];
    }
}
