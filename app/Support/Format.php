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
     * A travel time in minutes: 45 → "45 min", 60 → "1 h", 90 → "1 h 30 min".
     */
    public static function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => __(':minutes min', ['minutes' => $rest]),
            $rest === 0 => __(':hours h', ['hours' => $hours]),
            default => __(':hours h :minutes min', ['hours' => $hours, 'minutes' => $rest]),
        };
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
        return self::areaNumber($decimal).' m²';
    }

    /**
     * The size of the units for sale, from the smallest and largest areas:
     * "Lotes de 250 a 1.200 m²" when all are lots, "De 250 a 1.200 m²"
     * otherwise, "Lotes de 250 m²" when they are all the same size. Without
     * units for sale (null), an empty string.
     */
    public static function lotSizes(?string $smallest, ?string $largest, bool $onlyLots): string
    {
        if ($smallest === null || $largest === null) {
            return '';
        }

        if (AreaInput::hundredthsFromDecimal($smallest) === AreaInput::hundredthsFromDecimal($largest)) {
            return $onlyLots ? __('Lots of :area', ['area' => self::area($smallest)]) : self::area($smallest);
        }

        $replace = ['from' => self::areaNumber($smallest), 'to' => self::area($largest)];

        return $onlyLots ? __('Lots from :from to :to', $replace) : __('From :from to :to', $replace);
    }

    private static function areaNumber(string $decimal): string
    {
        $hundredths = AreaInput::hundredthsFromDecimal($decimal);
        $decimals = $hundredths % 100 === 0 ? 0 : ($hundredths % 10 === 0 ? 1 : 2);

        return number_format($hundredths / 100, $decimals, ',', '.');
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
