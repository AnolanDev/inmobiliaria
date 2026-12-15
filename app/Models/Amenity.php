<?php

namespace App\Models;

use App\Enums\AmenityIcon;
use Database\Factories\AmenityFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * An amenity of the catalog (pool, BBQ area…), managed by administrators.
 * One used by a project is never deleted, only deactivated: an inactive
 * amenity is no longer offered for projects, but the projects that already
 * have it keep showing it (panel and public site).
 *
 * Not mass assignable: the actions in App\Actions\Amenities set every attribute.
 *
 * @property int $id
 * @property string $name reference data in Spanish, not translated
 * @property AmenityIcon $icon
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AmenityProject|null $pivot
 * @property-read Collection<int, Project> $projects
 */
class Amenity extends Model
{
    /** @use HasFactory<AmenityFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'icon' => AmenityIcon::class,
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Project, $this, AmenityProject, 'pivot'>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)
            ->using(AmenityProject::class)
            ->withPivot('status', 'sort_order')
            ->withTimestamps();
    }
}
