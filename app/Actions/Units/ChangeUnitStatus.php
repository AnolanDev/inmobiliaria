<?php

namespace App\Actions\Units;

use App\Enums\UnitStatus;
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
 * Selling a unit that has a current reservation (E4a) goes through the
 * reservation instead.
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

            $locked->status = $to;
            $locked->save();
            $this->history->status($locked, $from, $to, $note, $actor);

            $unit->status = $to;
            $unit->syncOriginalAttribute('status');
        });
    }
}
