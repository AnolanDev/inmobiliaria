<?php

use Illuminate\Support\Str;

/*
 * The repository is public: the trade name and the brand phrases never go
 * into it; they are loaded from the site settings. The terms to look for
 * come from BRAND_GUARD_TERMS (several separated by "|"), set outside the
 * repository, so this file never contains them. Without the variable the
 * test is skipped.
 */

it('keeps the trade name and the brand phrases out of the repository', function () {
    $terms = array_values(array_filter(array_map(trim(...), explode('|', (string) env('BRAND_GUARD_TERMS', '')))));

    if ($terms === []) {
        $this->markTestSkipped('BRAND_GUARD_TERMS is not set (for example in .env.testing): the trade name was not checked.');
    }

    $normalize = fn (string $text): string => Str::lower(Str::ascii($text));
    $needles = array_map($normalize, $terms);
    $files = [base_path('CLAUDE.md'), base_path('README.md')];

    foreach (['app', 'config', 'database', 'routes', 'resources', 'lang', 'tests', 'docs'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            // Reference data (DIVIPOLA place names), not text written for this project.
            if ($file->isFile() && ! str_starts_with($file->getPathname(), database_path('data'))) {
                $files[] = $file->getPathname();
            }
        }
    }

    $found = [];

    foreach (array_filter($files, is_file(...)) as $path) {
        $content = (string) file_get_contents($path);

        if (str_contains($content, "\0")) {
            continue;
        }

        $text = $normalize($content);

        foreach ($needles as $index => $needle) {
            if (str_contains($text, $needle)) {
                // Only the file and the term's position in the list: the output never repeats the term.
                $found[] = Str::after($path, base_path().DIRECTORY_SEPARATOR).' (term '.($index + 1).')';
            }
        }
    }

    expect($found)->toBe([]);
});
