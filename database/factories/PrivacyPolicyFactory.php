<?php

namespace Database\Factories;

use App\Models\PrivacyPolicy;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invented policy texts only. Versions are large numbers so they never
 * clash with versions made through the panel in the same test.
 *
 * @extends Factory<PrivacyPolicy>
 */
class PrivacyPolicyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'version' => fake()->unique()->numberBetween(1000, 60000),
            'body' => "# Política inventada\n\nTexto de prueba sin valor legal.",
            'created_by' => User::factory()->admin(),
        ];
    }

    /**
     * Published now.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'published_at' => now(),
            'published_by' => $attributes['created_by'],
        ]);
    }
}
