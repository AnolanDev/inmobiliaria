<?php

namespace App\Actions\Units;

use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Block, unblock or sell a unit directly (administrators only, always with
 * a note). The unit is locked without waiting, its status is checked against
 * the one the person saw, and the change and its event are saved together.
 * A unit created by mistake is blocked with a note: units are never deleted.
 *
 * A unit with a current reservation cannot be blocked or sold directly:
 * release the reservation or convert it into a sale (E4b).
 */
class ChangeUnitStatus
{
    /** @var array<string, list<string>> from => allowed targets */
    private const TRANSITIONS = [
        'available' => ['blocked', 'sold'],
        'blocked' => ['available'],
        'sold' => [],
    ];

    public function __construct(
        private LockUnit $lockUnit,
        private UnitHistory $history,
    ) {}

    /**
     * @param  UnitStatus  $from  the status the person saw
     *
     * @throws ValidationException
     */
    public function handle(Unit $unit, UnitStatus $from, UnitStatus $to, string $note, User $actor): void
    {
        if (! in_array($to->value, self::TRANSITIONS[$from->value], true)) {
            throw ValidationException::withMessages(['unit' => __('That change of status is not allowed.')]);
        }

        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('Write a note explaining the change.')]);
        }

        if (mb_strlen($note) > 1000) {
            throw ValidationException::withMessages(['note' => __('The note can have up to 1.000 characters.')]);
        }

        DB::transaction(function () use ($unit, $from, $to, $note, $actor): void {
            $locked = $this->lockUnit->handle($unit->id);

            if ($locked->status !== $from) {
                throw ValidationException::withMessages([
                    'unit' => __('The unit changed in the meantime: it is now :status. Reload the page.', ['status' => mb_strtolower($locked->status->label())]),
                ]);
            }

            // A plain read is enough (and takes no gap locks): every write to
            // a unit's reservations locks the unit first, and this
            // transaction already holds it.
            $reserved = $to !== UnitStatus::Available && Reservation::query()
                ->current()
                ->where('unit_id', $locked->id)
                ->exists();

            if ($reserved) {
                throw ValidationException::withMessages([
                    'unit' => __('This unit has a current reservation: release it or convert it into a sale.'),
                ]);
            }

            $locked->status = $to;
            $locked->save();
            $this->history->status($locked, $from, $to, $note, $actor);

            $unit->status = $to;
            $unit->syncOriginalAttribute('status');
        });
    }
}
