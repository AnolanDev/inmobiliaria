<?php

namespace App\Actions\Units;

use App\Models\Unit;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Locks a unit's row for the rest of the transaction without waiting
 * (FOR UPDATE NOWAIT). If someone else holds it, MariaDB answers at once
 * with error 1205 and the person gets a message instead of a long wait.
 */
class LockUnit
{
    /** MariaDB's lock wait timeout, also raised by NOWAIT. */
    private const LOCK_WAIT_TIMEOUT = 1205;

    /**
     * Must run inside a transaction.
     *
     * @throws ValidationException on "unit" when the unit is locked by someone else
     */
    public function handle(int $unitId): Unit
    {
        try {
            return Unit::query()->whereKey($unitId)->lock('for update nowait')->firstOrFail();
        } catch (QueryException $exception) {
            throw self::translate($exception);
        }
    }

    /**
     * Error 1205 as a message for the person; anything else unchanged.
     */
    public static function translate(QueryException $exception): QueryException|ValidationException
    {
        if ((int) ($exception->errorInfo[1] ?? 0) !== self::LOCK_WAIT_TIMEOUT) {
            return $exception;
        }

        return ValidationException::withMessages([
            'unit' => __('Someone else is changing this unit right now. Try again in a few seconds.'),
        ]);
    }
}
