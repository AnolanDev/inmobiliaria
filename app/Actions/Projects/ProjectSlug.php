<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Str;

/**
 * Unique URL slug for a new project. Never only digits, so it never
 * clashes with the previous website's project addresses, which redirect
 * by legacy id (E7; the projects_slug_has_letter CHECK enforces it in the
 * database too).
 */
class ProjectSlug
{
    private const BASE_MAX_LENGTH = 240;

    public function for(string $name): string
    {
        $base = Str::slug($name);

        if (preg_match('/[a-z]/', $base) !== 1) {
            $base = 'proyecto-'.$base;
        }

        // Room for a "-N" suffix within the 255-character column.
        $base = trim(substr($base, 0, self::BASE_MAX_LENGTH), '-');

        $slug = $base;
        $suffix = 2;

        while (Project::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
