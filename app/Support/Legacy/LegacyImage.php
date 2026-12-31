<?php

namespace App\Support\Legacy;

/**
 * An image of the previous website: a JSON object with its sizes
 * (thumbnail, medium, large, original) or a plain path. The versions are
 * offered from the largest down: "original" first and, without it, the
 * largest one there is.
 */
final class LegacyImage
{
    /** From the largest down. */
    public const SIZES = ['original', 'large', 'medium', 'thumbnail'];

    /** The size of a plain path, which comes without sizes. */
    public const PLAIN = 'path';

    /**
     * The versions of one image, largest first.
     *
     * @return list<array{size: string, reference: string}>
     */
    public static function versions(mixed $value): array
    {
        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '') {
                return [];
            }

            $decoded = json_decode($trimmed, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return [['size' => self::PLAIN, 'reference' => $trimmed]];
            }

            $value = $decoded;
        }

        // A JSON string: a plain path written as JSON.
        if (is_string($value)) {
            return trim($value) === '' ? [] : [['size' => self::PLAIN, 'reference' => trim($value)]];
        }

        if (! is_array($value)) {
            return [];
        }

        // A list where one image was expected (a cover saved as a gallery): its first image.
        if (array_is_list($value)) {
            return $value === [] ? [] : self::versions($value[0]);
        }

        $versions = [];

        foreach (self::SIZES as $size) {
            $reference = self::reference($value[$size] ?? null);

            if ($reference !== null) {
                $versions[] = ['size' => $size, 'reference' => $reference];
            }
        }

        return $versions;
    }

    /**
     * The images of a gallery, each with its versions, largest first.
     *
     * @return list<list<array{size: string, reference: string}>>
     */
    public static function gallery(mixed $value): array
    {
        if (is_string($value)) {
            $value = trim($value) === '' ? null : json_decode($value, true);
        }

        if (! is_array($value) || ! array_is_list($value)) {
            return [];
        }

        return array_values(array_filter(array_map(self::versions(...), $value), fn (array $versions): bool => $versions !== []));
    }

    /**
     * A size's path: a string, or an object carrying it as "path" or "url".
     */
    private static function reference(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['path'] ?? $value['url'] ?? null;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
