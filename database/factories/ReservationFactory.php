<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use App\Support\ReservationDeadline;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invented reservations only: never real clients, documents or phones. The
 * terms are a fixed, consistent copy (the reservation amount is below the
 * agreed price). No history rows are created: tests that need them use the
 * actions.
 *
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $reservedAt = now()->subHour();

        return [
            'unit_id' => Unit::factory(),
            'user_id' => User::factory()->advisor(),
            'client_name' => 'Cliente Inventado '.fake()->unique()->numberBetween(1, 99999),
            'client_document_type' => DocumentType::Cc,
            'client_document_number' => (string) fake()->numberBetween(10_000_000, 99_999_999),
            'client_phone' => '+573'.fake()->numerify('#########'),
            'client_email' => null,
            'client_consent_at' => $reservedAt,
            'agreed_price' => 120_000_000,
            'reservation_amount' => 5_000_000,
            'down_payment_percent' => 30,
            'down_payment_installments' => 6,
            'balance_installments' => 36,
            'amount_received' => 5_000_000,
            'received_on' => ReservationDeadline::localDate($reservedAt),
            'reserved_at' => $reservedAt,
            'expires_at' => ReservationDeadline::for($reservedAt, 8),
            'status' => ReservationStatus::Active,
        ];
    }

    /**
     * Still marked active, but its deadline passed (the scheduled expiry
     * has not run yet).
     */
    public function pastDeadline(): static
    {
        return $this->state(function (array $attributes): array {
            $reservedAt = now()->subDays(12);

            return [
                'client_consent_at' => $reservedAt,
                'received_on' => ReservationDeadline::localDate($reservedAt),
                'reserved_at' => $reservedAt,
                'expires_at' => ReservationDeadline::for($reservedAt, 8),
            ];
        });
    }

    public function released(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => ReservationStatus::Released]);
    }
}
