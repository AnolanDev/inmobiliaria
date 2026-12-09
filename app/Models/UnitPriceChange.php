<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A unit's price as it was set (created, csv_import) or changed (edit,
 * reference_update). Append-only: triggers reject UPDATE and DELETE.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $user_id
 * @property string $source created, csv_import, edit or reference_update
 * @property string|null $area_m2_before
 * @property string $area_m2_after
 * @property int|null $price_per_m2_before
 * @property int $price_per_m2_after
 * @property int|null $price_before
 * @property int $price_after
 * @property bool|null $custom_before
 * @property bool $custom_after
 * @property string $note
 * @property Carbon $occurred_at
 * @property-read User $user
 */
class UnitPriceChange extends Model
{
    public const SOURCE_CREATED = 'created';

    public const SOURCE_CSV_IMPORT = 'csv_import';

    public const SOURCE_EDIT = 'edit';

    public const SOURCE_REFERENCE_UPDATE = 'reference_update';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'area_m2_before' => 'decimal:2',
            'area_m2_after' => 'decimal:2',
            'price_per_m2_before' => 'integer',
            'price_per_m2_after' => 'integer',
            'price_before' => 'integer',
            'price_after' => 'integer',
            'custom_before' => 'boolean',
            'custom_after' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
