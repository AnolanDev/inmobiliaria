<?php

namespace App\Support;

use Intervention\Image\Drivers\Gd\Driver;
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
     * A centered square of $size pixels (smaller if the photo is smaller;
     * never enlarged), for portraits.
     *
     * @return array{bytes: string, width: int, height: int}
     *
     * @throws InvalidPhoto
     */
    public function processSquare(string $path, int $size): array
    {
        return $this->transform($path, function (ImageInterface $image) use ($size): array {
            $side = min($size, $image->width(), $image->height());

            return $this->encode($image->cover($side, $side));
        });
    }

    /**
     * Checks the file, decodes it upright and hands it to $transform.
     *
     * @template TResult
     *
     * @param  \Closure(ImageInterface): TResult  $transform
     * @return TResult
     *
     * @throws InvalidPhoto
     */
    private function transform(string $path, \Closure $transform): mixed
    {
        $type = FileType::detect($path);

        if (in_array($type, self::HEIC_TYPES, true)) {
            throw new InvalidPhoto(__('HEIC photos (iPhone) are not supported. Convert the photo to JPG and upload it again.'));
        }

        if (! in_array($type, self::ACCEPTED_TYPES, true)) {
            throw new InvalidPhoto(__('Only JPG, PNG or WebP photos are accepted.'));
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

        try {
            return $transform((new ImageManager(Driver::class, autoOrientation: true, decodeAnimation: false))->decodePath($path));
        } catch (ImageException) {
            throw new InvalidPhoto(__('The file is not a valid image.'));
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
