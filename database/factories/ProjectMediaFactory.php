<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectMedia;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Photo rows only: the paths point to no real file. Tests that need files
 * upload invented images through the panel.
 *
 * @extends Factory<ProjectMedia>
 */
class ProjectMediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::random(40);

        return [
            'project_id' => Project::factory(),
            'path_web' => 'projects/photos/'.$name.'-web.webp',
            'path_thumb' => 'projects/photos/'.$name.'-thumb.webp',
            'width' => 1920,
            'height' => 1280,
            'alt' => 'Vista del proyecto',
            'sort_order' => 0,
            'is_cover' => false,
        ];
    }

    public function cover(): static
    {
        return $this->state(fn (array $attributes) => ['is_cover' => true]);
    }
}
