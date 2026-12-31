<?php

namespace Database\Factories;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use App\Support\AreaInput;
use App\Support\UnitPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invented units only: never codes, areas or prices of real projects. The
 * price is always computed from the area and the value per m², as the
 * database requires, so overriding either keeps it consistent. No history
 * rows are created: tests that need them use the actions.
 *
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'code' => 'U-'.fake()->unique()->numberBetween(1, 999999),
            'type' => UnitType::Lot,
            'area_m2' => AreaInput::toDecimal(fake()->numberBetween(9_000, 60_000)),
            'price_per_m2' => fake()->numberBetween(80, 600) * 1_000,
            'price_per_m2_is_custom' => false,
            'price' => fn (array $attributes): int => UnitPrice::for(
                AreaInput::hundredthsFromDecimal((string) $attributes['area_m2']),
                (int) $attributes['price_per_m2'],
            ),
            'status' => UnitStatus::Available,
            'description' => null,
        ];
    }

    public function blocked(): static
    {
        return $this->state(fn (array $attributes) => ['status' => UnitStatus::Blocked]);
    }

    public function sold(): static
    {
        return $this->state(fn (array $attributes) => ['status' => UnitStatus::Sold]);
    }

    /**
     * A value per m² typed for this unit instead of the project's reference.
     */
    public function customPrice(int $pricePerM2): static
    {
        return $this->state(fn (array $attributes) => [
            'price_per_m2' => $pricePerM2,
            'price_per_m2_is_custom' => true,
        ]);
    }
}
