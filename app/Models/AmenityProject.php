<?php

namespace App\Models;

use App\Enums\AmenityStatus;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * An amenity in a project, with its status and its place in the project's
 * order.
 *
 * @property int $id
 * @property int $project_id
 * @property int $amenity_id
 * @property AmenityStatus $status
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AmenityProject extends Pivot
{
    public $incrementing = true;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AmenityStatus::class,
            'sort_order' => 'integer',
        ];
    }
}
