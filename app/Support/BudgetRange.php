<?php

namespace App\Support;

use App\Models\Unit;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * A budget of the catalog filter and of the home search
 * (config/catalog.php), whole COP: the units priced above "from" and up to
 * "to", either side open when null. The configured "up to" budgets are
 * cumulative (from is null), and only the last one, "more than", has a
 * floor. Its key in the URL ("presupuesto") is "from-to" with the open
 * side empty: "-60000000", "250000000-". A key that is not configured
 * matches nothing, so the filter is ignored.
 */
final readonly class BudgetRange
{
    public function __construct(
        public ?int $from,
        public ?int $to,
    ) {}

    /**
     * @return list<self> the configured budgets, in order
     */
    public static function all(): array
    {
        /** @var list<array{from: int|null, to: int|null}> $budgets */
        $budgets = config()->array('catalog.budgets');

        return array_map(fn (array $budget): self => new self($budget['from'], $budget['to']), $budgets);
    }

    public static function fromKey(string $key): ?self
    {
        foreach (self::all() as $budget) {
            if ($budget->key() === $key) {
                return $budget;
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
        return match (true) {
            $this->to === null => __('More than :amount', ['amount' => Format::money((int) $this->from)]),
            $this->from === null => __('Up to :amount', ['amount' => Format::money($this->to)]),
            default => __(':from to :to', ['from' => Format::money($this->from), 'to' => Format::money($this->to)]),
        };
    }

    /**
     * Keeps the units within the budget.
     *
     * @param  Builder<Unit>|QueryBuilder  $units
     */
    public function apply(Builder|QueryBuilder $units): void
    {
        if ($this->from !== null) {
            $units->where('units.price', '>', $this->from);
        }

        if ($this->to !== null) {
            $units->where('units.price', '<=', $this->to);
        }
    }
}
