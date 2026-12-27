<?php

namespace App\Support;

/**
 * Where Blade and Livewire keep the compiled views (config/view.php).
 *
 * An installation from a release package (it has the RELEASE file of
 * deploy/build.sh) keeps them inside its own release, in
 * bootstrap/cache/views, and they go away with the release. Every release
 * shares storage (shared/storage), and Livewire names its compiled
 * components by their path relative to the application and trusts them
 * while they are newer than their source: in a shared folder, a new release
 * would serve the components the previous one compiled (the package keeps
 * the commit's file dates, older than any compiled file).
 *
 * Anywhere else (local, tests, CI), the framework's default.
 */
final class CompiledViewPath
{
    public static function for(string $basePath, string $storagePath): string
    {
        if (is_file($basePath.'/RELEASE')) {
            return $basePath.'/bootstrap/cache/views';
        }

        $shared = $storagePath.'/framework/views';

        return realpath($shared) ?: $shared;
    }
}
