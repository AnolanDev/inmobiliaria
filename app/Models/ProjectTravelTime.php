<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * How long it takes to reach the project from a place ("El pueblo · 1 h"),
 * in the order chosen for the project. Written only by
 * App\Actions\Projects\SetProjectTravelTimes.
 *
 * @property int $id
 * @property int $project_id
 * @property string $place
 * @property int $minutes
 * @property int $sort_order 1 to 8
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ProjectTravelTime extends Model
{
    public const MAX = 8;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['minutes' => 'integer', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
