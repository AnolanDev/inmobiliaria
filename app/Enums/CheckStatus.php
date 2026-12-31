<?php

namespace App\Enums;

/**
 * The outcome of one environment check (app:doctor and the "Server" page).
 * Unknown is never a pass: the check could not run (for example, the server
 * cannot reach itself over HTTP).
 */
enum CheckStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Failed = 'failed';
    case Unknown = 'unknown';
    case Info = 'info';

    public function symbol(): string
    {
        return match ($this) {
            self::Ok => '✓',
            self::Warning => '!',
            self::Failed => '✗',
            self::Unknown => '?',
            self::Info => 'i',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Ok => __('Correct'),
            self::Warning => __('Warning'),
            self::Failed => __('Failed'),
            self::Unknown => __('Not checkable'),
            self::Info => __('Information'),
        };
    }
}
