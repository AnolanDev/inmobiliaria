<?php

namespace Database\Factories;

use App\Models\Country;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'country_id' => Country::factory(),
            'code' => (string) fake()->unique()->numberBetween(1000, 9999),
            'name' => 'Departamento '.fake()->unique()->word(),
        ];
    }
}
