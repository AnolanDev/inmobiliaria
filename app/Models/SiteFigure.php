<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A trust figure of the home page ("+300", "families with their lot"): up
 * to four, in order (positions 1 to 4, unique in the database).
 *
 * @property int $id
 * @property string $value
 * @property string $label
 * @property int $sort_order 1 to 4
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SiteFigure extends Model
{
    public const MAX = 4;

    /**
     * @var list<string>
     */
    protected $fillable = ['value', 'label', 'sort_order'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }
}
