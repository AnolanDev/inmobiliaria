<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of "El precio incluye", part of the project's legal details:
 * only administrators change them (App\Actions\Projects\SaveProjectLegalInfo).
 *
 * @property int $id
 * @property int $project_id
 * @property string $label
 * @property int $sort_order 1 to 8
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ProjectPriceInclusion extends Model
{
    public const MAX = 8;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
