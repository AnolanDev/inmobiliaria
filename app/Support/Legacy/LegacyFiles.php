<?php

namespace App\Support\Legacy;

/**
 * The previous website's files (config/legacy.php), only ever read. A
 * reference from its database may be a relative path ("projects/a.jpg"),
 * one under /storage/ or a full URL on its old domain: all of them are
 * read from the storage folder. A reference that leaves the folder is
 * refused.
 */
final readonly class LegacyFiles
{
    public function __construct(
        private string $root,
        private ?string $overridesRoot = null,
    ) {}

    /**
     * From config/legacy.php, or null while LEGACY_STORAGE_PATH is not set.
     */
    public static function fromConfig(): ?self
    {
        $root = config('legacy.storage_path');
        $overrides = config('legacy.video_overrides_path');

        if (! is_string($root) || trim($root) === '') {
            return null;
        }

        return new self($root, is_string($overrides) && trim($overrides) !== '' ? $overrides : null);
    }

    /**
     * The path inside the storage folder that a reference points to, or
     * null when it is empty or tries to leave the folder.
     */
    public static function relative(string $reference): ?string
    {
        $path = trim($reference);

        if (preg_match('#^https?://#i', $path) === 1) {
            $path = (string) parse_url($path, PHP_URL_PATH);
        } else {
            $path = (string) strtok($path, '?#');
        }

        $path = ltrim(rawurldecode($path), '/');

        foreach (['public/storage/', 'storage/', 'public/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));

                break;
            }
        }

        if ($path === '' || str_contains($path, "\0") || in_array('..', explode('/', $path), true)) {
            return null;
        }

        return $path;
    }

    /**
     * The absolute path of a file of the storage folder, or null when it
     * does not exist there.
     */
    public function find(string $relative): ?string
    {
        return self::inside($this->root, $relative);
    }

    /**
     * A video: the one of the overrides folder when there is one with the
     * same relative path, or else the original.
     *
     * @return array{path: string, override: bool}|null
     */
    public function findVideo(string $relative): ?array
    {
        $override = $this->overridesRoot === null ? null : self::inside($this->overridesRoot, $relative);

        if ($override !== null) {
            return ['path' => $override, 'override' => true];
        }

        $original = $this->find($relative);

        return $original === null ? null : ['path' => $original, 'override' => false];
    }

    private static function inside(string $root, string $relative): ?string
    {
        $base = realpath($root);
        $file = realpath(rtrim($root, '/').'/'.$relative);

        if ($base === false || $file === false || ! is_file($file) || ! str_starts_with($file, rtrim($base, '/').'/')) {
            return null;
        }

        return $file;
    }
}
