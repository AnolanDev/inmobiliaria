<?php

namespace Database\Factories;

use App\Enums\AmenityIcon;
use App\Models\Amenity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invented amenities only. The names carry a number so they never clash
 * with the starting catalog loaded by the migration.
 *
 * @extends Factory<Amenity>
 */
class AmenityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Amenidad de prueba '.fake()->unique()->numberBetween(1, 999999),
            'icon' => fake()->randomElement(AmenityIcon::cases()),
            'sort_order' => fake()->numberBetween(100, 999),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
