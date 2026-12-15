<?php

namespace App\Support;

use App\Models\Unit;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * A lot size range of the catalog filter (config/catalog.php), in m²: the
 * units above "from" and up to "to", either side open when null. Its key in
 * the URL ("tamano") is "from-to" with the open side empty: "-300",
 * "300-600", "1000-".
 */
final readonly class LotSizeRange
{
    public function __construct(
        public ?int $from,
        public ?int $to,
    ) {}

    /**
     * @return list<self> the configured ranges, in order
     */
    public static function all(): array
    {
        /** @var list<array{from: int|null, to: int|null}> $ranges */
        $ranges = config()->array('catalog.lot_sizes');

        return array_map(fn (array $range): self => new self($range['from'], $range['to']), $ranges);
    }

    public static function fromKey(string $key): ?self
    {
        foreach (self::all() as $range) {
            if ($range->key() === $key) {
                return $range;
            }
        }

        return null;
    }

    public function key(): string
    {
        return $this->from.'-'.$this->to;
    }

    public function label(): string
    {
        $from = number_format((int) $this->from, 0, ',', '.');
        $to = number_format((int) $this->to, 0, ',', '.');

        return match (true) {
            $this->from === null => __('Up to :to m²', ['to' => $to]),
            $this->to === null => __('More than :from m²', ['from' => $from]),
            default => __(':from to :to m²', ['from' => $from, 'to' => $to]),
        };
    }

    /**
     * Keeps the units of the range.
     *
     * @param  Builder<Unit>|QueryBuilder  $units
     */
    public function apply(Builder|QueryBuilder $units): void
    {
        if ($this->from !== null) {
            $units->where('units.area_m2', '>', $this->from);
        }

        if ($this->to !== null) {
            $units->where('units.area_m2', '<=', $this->to);
        }
    }
}
