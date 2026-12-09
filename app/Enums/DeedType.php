<?php

namespace App\Enums;

/**
 * The deed of the project's lots (legal details; only administrators change
 * it). "Other" goes with a text of its own (deed_type_other).
 */
enum DeedType: string
{
    case Individual = 'individual';
    case InProcess = 'in_process';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Individual => __('Individual deed'),
            self::InProcess => __('Deed in process'),
            self::Other => __('Other'),
        };
    }

    /**
     * @return array<string, string> value => translated label
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }
}
