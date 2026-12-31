<?php

namespace Database\Factories;

use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invented countries. Colombia itself comes from the DIVIPOLA migration.
 *
 * @extends Factory<Country>
 */
class CountryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // "X?" codes are reserved for user-assigned use in ISO 3166-1.
            'code' => 'X'.strtoupper(fake()->unique()->randomLetter()),
            'name' => 'País '.fake()->unique()->word(),
        ];
    }
}
