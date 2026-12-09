<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A change of a reservation's agreed terms by an administrator (negotiated
 * terms), with every value before and after. Append-only: triggers reject
 * UPDATE and DELETE.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int $user_id
 * @property int $agreed_price_before
 * @property int $agreed_price_after
 * @property int $reservation_amount_before
 * @property int $reservation_amount_after
 * @property int $down_payment_percent_before
 * @property int $down_payment_percent_after
 * @property int $down_payment_installments_before
 * @property int $down_payment_installments_after
 * @property int $balance_installments_before
 * @property int $balance_installments_after
 * @property string $note
 * @property Carbon $occurred_at
 * @property-read User $user
 */
class ReservationTermChange extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'agreed_price_before' => 'integer',
            'agreed_price_after' => 'integer',
            'reservation_amount_before' => 'integer',
            'reservation_amount_after' => 'integer',
            'down_payment_percent_before' => 'integer',
            'down_payment_percent_after' => 'integer',
            'down_payment_installments_before' => 'integer',
            'down_payment_installments_after' => 'integer',
            'balance_installments_before' => 'integer',
            'balance_installments_after' => 'integer',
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
