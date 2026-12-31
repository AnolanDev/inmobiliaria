<?php

namespace App\Support\Doctor;

use Symfony\Component\Process\ExecutableFinder;

/**
 * What the running PHP offers: the console PHP for app:doctor, the web PHP
 * for the "Server" page (the hosting may configure them differently). The
 * checks read it through this class so tests can stand in another one.
 * Nothing here returns a path.
 */
class PhpRuntime
{
    public function version(): string
    {
        return PHP_VERSION;
    }

    public function sapi(): string
    {
        return PHP_SAPI;
    }

    /**
     * The name of the PHP binary (never its path): php-cgi cannot run Artisan.
     */
    public function binaryName(): string
    {
        return basename(PHP_BINARY);
    }

    public function hasExtension(string $name): bool
    {
        return extension_loaded($name);
    }

    public function supportsWebp(): bool
    {
        return function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false) === true;
    }

    /**
     * Whether a function exists and is not in disable_functions.
     */
    public function canCall(string $function): bool
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return function_exists($function) && ! in_array($function, $disabled, true);
    }

    public function ini(string $key): string
    {
        return (string) ini_get($key);
    }

    /**
     * Whether a program is on the PATH, without running it.
     */
    public function hasExecutable(string $name): bool
    {
        return (new ExecutableFinder)->find($name) !== null;
    }

    public function opcacheLoaded(): bool
    {
        return extension_loaded('Zend OPcache');
    }

    /**
     * The opcache counters of this PHP, without the list of cached scripts
     * (their paths): null when they cannot be read (not loaded, or its API
     * closed with opcache.restrict_api).
     *
     * @return array{enabled: bool, hit_rate: float, used_memory: int, free_memory: int, cached_scripts: int}|null
     */
    public function opcache(): ?array
    {
        if (! function_exists('opcache_get_status')) {
            return null;
        }

        $status = @opcache_get_status(false);

        if (! is_array($status)) {
            return null;
        }

        return [
            'enabled' => (bool) ($status['opcache_enabled'] ?? false),
            'hit_rate' => (float) ($status['opcache_statistics']['opcache_hit_rate'] ?? 0),
            'used_memory' => (int) ($status['memory_usage']['used_memory'] ?? 0),
            'free_memory' => (int) ($status['memory_usage']['free_memory'] ?? 0),
            'cached_scripts' => (int) ($status['opcache_statistics']['num_cached_scripts'] ?? 0),
        ];
    }
}
