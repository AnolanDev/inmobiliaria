<?php

namespace App\Enums;

/**
 * What happened to a visit request. The visitor or the system does
 * received, repeated and the automatic assignment (no user); the staff,
 * the rest, always with a note for status changes and notes.
 */
enum LeadEventType: string
{
    case Received = 'received';
    case Repeated = 'repeated';
    case Assigned = 'assigned';
    case StatusChanged = 'status_changed';
    case NoteAdded = 'note_added';

    public function label(): string
    {
        return match ($this) {
            self::Received => __('Request received'),
            self::Repeated => __('Requested again'),
            self::Assigned => __('Assigned'),
            self::StatusChanged => __('Status changed'),
            self::NoteAdded => __('Note'),
        };
    }
}
