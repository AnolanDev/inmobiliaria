<?php

namespace App\Models;

use App\Enums\ProjectServiceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A service the project has (water, electricity…), with an optional detail.
 * Written only by App\Actions\Projects\SetProjectServices.
 *
 * @property int $id
 * @property int $project_id
 * @property ProjectServiceType $service
 * @property string|null $detail
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ProjectService extends Model
{
    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['service' => ProjectServiceType::class];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
