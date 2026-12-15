<?php

namespace Database\Factories;

use App\Enums\Zone;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\ProjectMedia;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Invented projects only: never names, prices or places of real projects.
 *
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * A draft with location, zone and financing. Add withCover() to make it
     * ready to be published.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Parcelación '.Str::title(fake()->word()).' '.fake()->unique()->numberBetween(1, 99999);

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'municipality_id' => Municipality::factory(),
            'zone' => fake()->randomElement(Zone::cases()),
            'description' => fake()->paragraph(),
            'reservation_amount' => fake()->numberBetween(1, 20) * 500_000,
            'down_payment_percent' => fake()->randomElement([20, 30]),
            'down_payment_installments' => fake()->randomElement([1, 6, 12]),
            'balance_installments' => fake()->randomElement([12, 36, 48, 60]),
            'reservation_days' => Project::DEFAULT_RESERVATION_DAYS,
            'published_at' => null,
            'legacy_id' => null,
        ];
    }

    /**
     * Published projects always have a cover photo.
     */
    public function published(): static
    {
        return $this->withCover()->state(fn (array $attributes) => ['published_at' => now()]);
    }

    /**
     * With a cover photo row (no real file behind it).
     */
    public function withCover(): static
    {
        return $this->has(ProjectMedia::factory()->cover(), 'photos');
    }

    /**
     * A draft without location, zone or financing, as the import creates them.
     */
    public function incomplete(): static
    {
        return $this->state(fn (array $attributes) => [
            'municipality_id' => null,
            'zone' => null,
            'reservation_amount' => null,
            'down_payment_percent' => null,
            'down_payment_installments' => null,
            'balance_installments' => null,
        ]);
    }
}
