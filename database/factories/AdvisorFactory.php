<?php

namespace Database\Factories;

use App\Models\Advisor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invented advisors only: never names, phones or emails of real people.
 * Phones use the 300 555 block and emails example.com.
 *
 * @extends Factory<Advisor>
 */
class AdvisorFactory extends Factory
{
    /**
     * A private profile (not shown on the public site).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1000, 9999);

        return [
            'name' => fake()->firstName().' '.fake()->lastName(),
            'email' => 'asesor'.$number.'@example.com',
            'phone' => '+57300555'.$number,
            'whatsapp' => '+57300555'.$number,
            'photo_path' => null,
            'social_links' => null,
            'is_public' => false,
            'public_authorized_at' => null,
            'sort_order' => 0,
        ];
    }

    /**
     * Shown on the public site, with the advisor's authorization recorded.
     */
    public function public(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_public' => true,
            'public_authorized_at' => now(),
        ]);
    }
}
