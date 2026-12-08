<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Display formatting. Instants are stored and computed in UTC and converted
 * to app.display_timezone (America/Bogota) only here, when shown; calendar
 * dates are shown as stored (calendarDate). Money is COP
 * in whole pesos; it does not depend on the intl extension.
 */
final class Format
{
    /**
     * 2026-06-15 17:30 UTC → "15/06/2026 12:30 p. m."
     */
    public static function dateTime(?DateTimeInterface $value): string
    {
        if ($value === null) {
            return '';
        }

        return self::toDisplayTimezone($value)->translatedFormat('d/m/Y g:i a');
    }

    /**
     * 2026-06-15 03:00 UTC → "14/06/2026" (it is still the 14th in Bogotá).
     */
    public static function date(?DateTimeInterface $value): string
    {
        if ($value === null) {
            return '';
        }

        return self::toDisplayTimezone($value)->format('d/m/Y');
    }

    /**
     * A calendar date (a `date` column, such as the day a payment was
     * received) is not an instant: it is shown as stored, never converted.
     * 2026-06-15 → "15/06/2026".
     */
    public static function calendarDate(?DateTimeInterface $value): string
    {
        return $value === null ? '' : $value->format('d/m/Y');
    }

    /**
     * 1250000 → "$ 1.250.000"
     */
    public static function money(int $pesos): string
    {
        $sign = $pesos < 0 ? '-' : '';

        return $sign.'$ '.number_format(abs($pesos), 0, ',', '.');
    }

    /**
     * A stored area ("1250.50") → "1.250,5 m²"; "212.35" → "212,35 m²".
     */
    public static function area(string $decimal): string
    {
        $hundredths = AreaInput::hundredthsFromDecimal($decimal);
        $decimals = $hundredths % 100 === 0 ? 0 : ($hundredths % 10 === 0 ? 1 : 2);

        return number_format($hundredths / 100, $decimals, ',', '.').' m²';
    }

    /**
     * A run of installments as people read it: "24 × $ 1.000.000" when all
     * are equal, "23 × $ 1.000.000 y la última de $ 1.000.012" when the last
     * one absorbs the remainder. The panel and the public site (E5b) use it.
     *
     * @param  list<int>  $installments
     */
    public static function installments(array $installments): string
    {
        if ($installments === []) {
            return '';
        }

        $first = $installments[0];
        $last = $installments[array_key_last($installments)];

        if ($last === $first) {
            return __(':count × :amount', ['count' => count($installments), 'amount' => self::money($first)]);
        }

        return __(':count × :amount and the last one of :last', [
            'count' => count($installments) - 1,
            'amount' => self::money($first),
            'last' => self::money($last),
        ]);
    }

    private static function toDisplayTimezone(DateTimeInterface $value): Carbon
    {
        return Carbon::instance($value)->setTimezone(config()->string('app.display_timezone'));
    }
}
