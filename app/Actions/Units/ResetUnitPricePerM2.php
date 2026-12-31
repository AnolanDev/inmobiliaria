<?php

namespace App\Actions\Units;

use App\Models\Unit;
use App\Models\UnitPriceChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Back to the reference value" (administrators only): a unit with its own
 * value per m² takes the project's reference again, loses the custom mark
 * and gets its price recalculated. Not for sold units.
 */
class ResetUnitPricePerM2
{
    public function __construct(
        private LockUnit $lockUnit,
        private UnitHistory $history,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Unit $unit, string $note, User $actor): void
    {
        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('Write a note explaining the change.')]);
        }

        if (mb_strlen($note) > 1000) {
            throw ValidationException::withMessages(['note' => __('The note can have up to 1.000 characters.')]);
        }

        DB::transaction(function () use ($unit, $note, $actor): void {
            $locked = $this->lockUnit->handle($unit->id);
            $reference = $locked->project->reference_price_per_m2;

            if ($locked->isSold()) {
                throw ValidationException::withMessages(['unit' => __('A sold unit keeps its code, type, area and price.')]);
            }

            if ($reference === null) {
                throw ValidationException::withMessages(['unit' => __('The project has no reference value per m².')]);
            }

            if (! $locked->price_per_m2_is_custom) {
                throw ValidationException::withMessages(['unit' => __('The unit already uses the reference value.')]);
            }

            $price = UnitInput::price($locked->areaHundredths(), $reference);

            if ($price['error'] !== null) {
                throw ValidationException::withMessages(['unit' => $price['error']]);
            }

            $before = UnitHistory::pricing($locked);
            $locked->forceFill([
                'price_per_m2' => $reference,
                'price_per_m2_is_custom' => false,
                'price' => $price['value'],
            ])->save();

            $this->history->price($locked, UnitPriceChange::SOURCE_EDIT, $before, $note, $actor);
            $unit->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }
}
