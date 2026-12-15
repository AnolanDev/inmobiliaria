<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * The note every change to an append-only history requires: trimmed, not
 * empty and up to 1.000 characters.
 */
final class HistoryNote
{
    public const MAX_LENGTH = 1000;

    /**
     * @throws ValidationException on "note"
     */
    public static function validated(string $note): string
    {
        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('Write a note explaining the change.')]);
        }

        if (mb_strlen($note) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['note' => __('The note can have up to 1.000 characters.')]);
        }

        return $note;
    }
}
