<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Municipality;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Municipality>
 */
class MunicipalityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'code' => (string) fake()->unique()->numberBetween(100000, 999999),
            'name' => 'Municipio '.fake()->unique()->word(),
            'latitude' => fake()->latitude(-4, 12),
            'longitude' => fake()->longitude(-79, -67),
        ];
    }
}
