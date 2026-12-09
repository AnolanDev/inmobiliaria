<?php

namespace App\Enums;

/**
 * One role per user. Administrators manage everything (and must use two-factor
 * authentication); editors manage content; advisors register reservations.
 */
enum Role: string
{
    case Admin = 'admin';
    case Editor = 'editor';
    case Advisor = 'advisor';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Administrator'),
            self::Editor => __('Content editor'),
            self::Advisor => __('Sales advisor'),
        };
    }

    /**
     * @return array<string, string> role value => translated label
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
