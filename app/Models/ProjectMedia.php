<?php

namespace App\Models;

use Database\Factories\ProjectMediaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A project photo: a web version and a thumbnail on the media disk, both
 * WebP without EXIF/GPS metadata. Not mass assignable: the project photo
 * actions set every attribute explicitly.
 *
 * @property int $id
 * @property int $project_id
 * @property string $path_web
 * @property string $path_thumb
 * @property int $width
 * @property int $height
 * @property string $alt
 * @property int $sort_order
 * @property bool $is_cover
 * @property int|null $cover_project_id generated: the project only for its cover
 * @property string|null $legacy_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 */
class ProjectMedia extends Model
{
    /** @use HasFactory<ProjectMediaFactory> */
    use HasFactory;

    protected $table = 'project_media';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'sort_order' => 'integer',
            'is_cover' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function webUrl(): string
    {
        return Storage::disk(config()->string('media.disk'))->url($this->path_web);
    }

    public function thumbUrl(): string
    {
        return Storage::disk(config()->string('media.disk'))->url($this->path_thumb);
    }
}
