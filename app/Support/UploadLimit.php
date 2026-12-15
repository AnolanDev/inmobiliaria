<?php

namespace App\Support;

/**
 * The largest file the server will actually take: the smaller of what the
 * product allows (config/media.php) and what PHP accepts per request
 * (upload_max_filesize and post_max_size). Livewire sends each file in a
 * single request, so both PHP limits apply in full.
 */
final readonly class UploadLimit
{
    /** Room for the rest of the multipart request inside post_max_size. */
    private const REQUEST_OVERHEAD_KILOBYTES = 64;

    public function __construct(
        private string $uploadMaxFilesize,
        private string $postMaxSize,
    ) {}

    public static function fromServer(): self
    {
        return new self((string) ini_get('upload_max_filesize'), (string) ini_get('post_max_size'));
    }

    /**
     * @param  int  $allowedKilobytes  what the product allows
     */
    public function kilobytes(int $allowedKilobytes): int
    {
        $limits = [$allowedKilobytes];

        $uploadMax = self::toKilobytes($this->uploadMaxFilesize);
        if ($uploadMax !== null) {
            $limits[] = $uploadMax;
        }

        $postMax = self::toKilobytes($this->postMaxSize);
        if ($postMax !== null) {
            $limits[] = max($postMax - self::REQUEST_OVERHEAD_KILOBYTES, 1);
        }

        return min($limits);
    }

    /**
     * For messages: 10240 → "10 MB", 1536 → "1,5 MB".
     */
    public static function label(int $kilobytes): string
    {
        $decimals = $kilobytes % 1024 === 0 ? 0 : 1;

        return number_format($kilobytes / 1024, $decimals, ',', '.').' MB';
    }

    /**
     * php.ini shorthand ("8M", "1G", "512K", "0") in kilobytes; null when
     * there is no limit (0 or empty).
     */
    private static function toKilobytes(string $value): ?int
    {
        $value = trim($value);

        if (preg_match('/^(\d+)\s*([KMG]?)$/i', $value, $matches) !== 1 || (int) $matches[1] === 0) {
            return null;
        }

        $number = (int) $matches[1];

        return match (strtoupper($matches[2])) {
            'G' => $number * 1024 * 1024,
            'M' => $number * 1024,
            'K' => $number,
            default => intdiv($number, 1024),
        };
    }
}
