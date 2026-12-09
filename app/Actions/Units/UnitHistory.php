<?php

namespace App\Actions\Units;

use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\UnitCorrection;
use App\Models\UnitEvent;
use App\Models\UnitPriceChange;
use App\Models\User;

/**
 * Writes the append-only histories of a unit. Called inside the same
 * transaction as the change it records.
 */
class UnitHistory
{
    /**
     * @param  Reservation|null  $reservation  the reservation a sale comes from
     */
    public function status(Unit $unit, ?UnitStatus $from, UnitStatus $to, string $note, User $actor, ?Reservation $reservation = null): void
    {
        (new UnitEvent)->forceFill([
            'unit_id' => $unit->id,
            'user_id' => $actor->id,
            'reservation_id' => $reservation?->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'occurred_at' => now(),
        ])->save();
    }

    /**
     * @param  array{area_m2: string, price_per_m2: int, price: int, custom: bool}|null  $before  null when the unit is new
     */
    public function price(Unit $unit, string $source, ?array $before, string $note, User $actor): void
    {
        (new UnitPriceChange)->forceFill([
            'unit_id' => $unit->id,
            'user_id' => $actor->id,
            'source' => $source,
            'area_m2_before' => $before['area_m2'] ?? null,
            'area_m2_after' => $unit->area_m2,
            'price_per_m2_before' => $before['price_per_m2'] ?? null,
            'price_per_m2_after' => $unit->price_per_m2,
            'price_before' => $before['price'] ?? null,
            'price_after' => $unit->price,
            'custom_before' => $before['custom'] ?? null,
            'custom_after' => $unit->price_per_m2_is_custom,
            'note' => $note,
            'occurred_at' => now(),
        ])->save();
    }

    public function correction(Unit $unit, string $field, string $oldValue, string $newValue, string $note, User $actor): void
    {
        (new UnitCorrection)->forceFill([
            'unit_id' => $unit->id,
            'user_id' => $actor->id,
            'field' => $field,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'note' => $note,
            'occurred_at' => now(),
        ])->save();
    }

    /**
     * The unit's pricing before a change.
     *
     * @return array{area_m2: string, price_per_m2: int, price: int, custom: bool}
     */
    public static function pricing(Unit $unit): array
    {
        return [
            'area_m2' => $unit->area_m2,
            'price_per_m2' => $unit->price_per_m2,
            'price' => $unit->price,
            'custom' => $unit->price_per_m2_is_custom,
        ];
    }
}
