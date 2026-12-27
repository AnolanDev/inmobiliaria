<?php

namespace App\Support\Doctor;

/**
 * The files of this installation that app:doctor looks at. The paths are
 * only used to look, never printed. In production each version lives in its
 * own folder, with .env and storage linked to the shared ones (E8a).
 */
final readonly class Installation
{
    /**
     * What Laravel needs (its documentation) plus the database driver and
     * what the photos need: gd with WebP, exif (orientation of phone photos)
     * and fileinfo (type by content).
     */
    public const BASE_EXTENSIONS = [
        'ctype', 'curl', 'dom', 'exif', 'fileinfo', 'filter', 'gd', 'hash', 'mbstring',
        'openssl', 'pcre', 'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml',
    ];

    public function __construct(
        public string $basePath,
        public string $publicPath,
        public string $storagePath,
        public string $environmentFile,
    ) {}

    public static function current(): self
    {
        return new self(base_path(), public_path(), storage_path(), app()->environmentFilePath());
    }

    public function path(string $relative): string
    {
        return $this->basePath.DIRECTORY_SEPARATOR.$relative;
    }

    public function publicPath(string $relative): string
    {
        return $this->publicPath.DIRECTORY_SEPARATOR.$relative;
    }

    public function storagePath(string $relative = ''): string
    {
        return $relative === '' ? $this->storagePath : $this->storagePath.DIRECTORY_SEPARATOR.$relative;
    }

    /**
     * The version in the RELEASE file the release package carries
     * (deploy/build.sh: "version=v1.0.0" and "commit=…" lines); null in a
     * development checkout.
     */
    public function release(): ?string
    {
        $file = $this->path('RELEASE');

        if (! is_file($file)) {
            return null;
        }

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (str_starts_with($line, 'version=')) {
                $version = trim(substr($line, strlen('version=')));

                return $version === '' ? null : $version;
            }
        }

        return null;
    }

    /**
     * The extensions this installation needs: the base ones plus every
     * "ext-*" the installed production packages require.
     *
     * @return list<string>
     */
    public function requiredExtensions(): array
    {
        $extensions = self::BASE_EXTENSIONS;
        $installed = json_decode((string) @file_get_contents($this->path('vendor/composer/installed.json')), true);

        if (is_array($installed) && is_array($installed['packages'] ?? null)) {
            $devPackages = is_array($installed['dev-package-names'] ?? null) ? $installed['dev-package-names'] : [];

            foreach ($installed['packages'] as $package) {
                if (! is_array($package) || in_array($package['name'] ?? null, $devPackages, true)) {
                    continue;
                }

                foreach (array_keys(is_array($package['require'] ?? null) ? $package['require'] : []) as $requirement) {
                    if (is_string($requirement) && str_starts_with($requirement, 'ext-')) {
                        $extensions[] = strtolower(substr($requirement, 4));
                    }
                }
            }
        }

        $extensions = array_values(array_unique($extensions));
        sort($extensions);

        return $extensions;
    }
}
