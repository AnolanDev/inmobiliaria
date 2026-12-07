<?php

namespace App\Actions\Reservations;

use App\Actions\Units\LockUnit;
use App\Enums\ReservationEventType;
use App\Models\Reservation;
use App\Models\User;
use App\Support\MoneyInput;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Negotiated terms: an administrator changes a current reservation's copy
 * of the terms (agreed price, reservation amount, down payment percent and
 * installments), always with a note. The change goes to its own history
 * (before and after) and to the reservation's events. The unit and the
 * project do not change.
 *
 * Locks the unit first and then the reservation, the same order as every
 * other action, so that they never deadlock.
 */
class ChangeReservationTerms
{
    public function __construct(
        private LockUnit $lockUnit,
        private ReservationHistory $history,
    ) {}

    /**
     * @param  array{agreed_price?: mixed, reservation_amount?: mixed, down_payment_percent?: mixed, down_payment_installments?: mixed, balance_installments?: mixed}  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, array $input, string $note, User $actor): void
    {
        Gate::forUser($actor)->authorize('changeTerms', $reservation);

        $terms = $this->validateTerms($input);
        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('Write a note explaining the change.')]);
        }

        if (mb_strlen($note) > 1000) {
            throw ValidationException::withMessages(['note' => __('The note can have up to 1.000 characters.')]);
        }

        DB::transaction(function () use ($reservation, $terms, $note, $actor): void {
            // Unit first, then reservation: the order of every other action.
            $this->lockUnit->handle($reservation->unit_id);
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isCurrent()) {
                throw ValidationException::withMessages(['reservation' => __('Only a current reservation can change its terms.')]);
            }

            $before = $locked->terms();

            if ($before === $terms) {
                throw ValidationException::withMessages(['reservation' => __('Change at least one of the terms.')]);
            }

            $locked->forceFill($terms)->save();
            $this->history->termChange($locked, $before, $note, $actor);
            $this->history->event($locked, ReservationEventType::TermsChanged, $note, $actor);

            $reservation->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{agreed_price: int, reservation_amount: int, down_payment_percent: int, down_payment_installments: int, balance_installments: int}
     *
     * @throws ValidationException
     */
    private function validateTerms(array $input): array
    {
        $money = fn (string $key): ?int => is_string($input[$key] ?? null) ? MoneyInput::parse(trim($input[$key])) : null;
        $agreedPrice = $money('agreed_price');
        $reservationAmount = $money('reservation_amount');

        /** @var array{down_payment_percent: int|string, down_payment_installments: int|string, balance_installments: int|string} $validated */
        $validated = Validator::make([
            ...$input,
            'agreed_price' => $agreedPrice,
            'reservation_amount' => $reservationAmount,
        ], [
            'agreed_price' => ['required', 'integer', 'min:1'],
            'reservation_amount' => ['required', 'integer', 'min:0'],
            'down_payment_percent' => ['required', 'integer', 'between:1,100'],
            'down_payment_installments' => ['required', 'integer', 'between:1,120'],
            'balance_installments' => ['required', 'integer', 'between:1,360'],
        ], [
            'agreed_price.required' => __('Write the agreed price in whole pesos, for example 120.000.000.'),
            'reservation_amount.required' => __('Write the amount in whole pesos, for example 5.000.000.'),
        ])->after(function ($validator) use ($agreedPrice, $reservationAmount): void {
            if ($agreedPrice !== null && $reservationAmount !== null && $reservationAmount >= $agreedPrice) {
                $validator->errors()->add('reservation_amount', __('The reservation amount must be below the agreed price.'));
            }
        })->validate();

        return [
            'agreed_price' => (int) $agreedPrice,
            'reservation_amount' => (int) $reservationAmount,
            'down_payment_percent' => (int) $validated['down_payment_percent'],
            'down_payment_installments' => (int) $validated['down_payment_installments'],
            'balance_installments' => (int) $validated['balance_installments'],
        ];
    }
}
