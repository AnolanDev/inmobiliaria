<?php

namespace Tests\Doubles;

use App\Support\Doctor\PhpRuntime;

/**
 * A healthy PHP 8.3 console, to break one thing at a time in the tests of
 * app:doctor and of the "Server" page.
 */
class FakePhpRuntime extends PhpRuntime
{
    public string $version = '8.3.38';

    public string $sapi = 'cli';

    public string $binaryName = 'php';

    /** @var list<string> */
    public array $missingExtensions = [];

    public bool $webp = true;

    /** @var list<string> */
    public array $disabledFunctions = [];

    /** @var list<string> */
    public array $missingExecutables = [];

    /** @var array<string, string> */
    public array $ini = [
        'memory_limit' => '256M',
        'max_execution_time' => '300',
        'upload_max_filesize' => '64M',
        'post_max_size' => '64M',
    ];

    public bool $opcacheLoaded = false;

    /** @var array{enabled: bool, hit_rate: float, used_memory: int, free_memory: int, cached_scripts: int}|null */
    public ?array $opcache = null;

    public function version(): string
    {
        return $this->version;
    }

    public function sapi(): string
    {
        return $this->sapi;
    }

    public function binaryName(): string
    {
        return $this->binaryName;
    }

    public function hasExtension(string $name): bool
    {
        return ! in_array($name, $this->missingExtensions, true);
    }

    public function supportsWebp(): bool
    {
        return $this->webp;
    }

    public function canCall(string $function): bool
    {
        return ! in_array($function, $this->disabledFunctions, true);
    }

    public function ini(string $key): string
    {
        return $this->ini[$key] ?? '';
    }

    public function hasExecutable(string $name): bool
    {
        return ! in_array($name, $this->missingExecutables, true);
    }

    public function opcacheLoaded(): bool
    {
        return $this->opcacheLoaded;
    }

    public function opcache(): ?array
    {
        return $this->opcache;
    }
}
