<?php

namespace App\Enums;

/**
 * When the visitor would like to visit, as chosen in the form.
 */
enum VisitPreference: string
{
    case ThisWeekend = 'this_weekend';
    case Weekdays = 'weekdays';
    case CallMe = 'call_me';

    public function label(): string
    {
        return match ($this) {
            self::ThisWeekend => __('This weekend'),
            self::Weekdays => __('On a weekday'),
            self::CallMe => __('Call me first'),
        };
    }

    /**
     * @return array<string, string> value => translated label
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $preference) {
            $options[$preference->value] = $preference->label();
        }

        return $options;
    }
}
