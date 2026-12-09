<?php

namespace App\Actions\Reservations;

use App\Enums\DocumentType;
use App\Enums\ReservationEventType;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use App\Support\ColombianPhone;
use App\Support\MoneyInput;
use App\Support\ReservationDeadline;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Reserves an available unit for a client whose payment was received. One
 * short transaction, nothing slow inside (no mail):
 *
 * 1. The unit is locked without waiting (FOR UPDATE NOWAIT): if another
 *    advisor is reserving it, MariaDB answers at once (1205) and the person
 *    gets a message.
 * 2. It must be available (not blocked or sold) and its project must have
 *    complete sale terms (it need not be published: pre-launch sales).
 * 3. An active reservation whose deadline passed is expired first, with its
 *    event (by the system).
 * 4. The reservation is saved with a copy of the terms (the unit's price and
 *    the project's terms) and its "created" event. The unique index on
 *    active_unit_id is the last guard against a second active reservation.
 *
 * Every write to a unit's reservations locks the unit first (here, in
 * ChangeReservationTerms and in E4b): unit first, then reservation. Every
 * plain read happens after that lock, so the transaction's snapshot sees
 * the latest committed reservations of the unit; for the same reason, this
 * action must not run inside a transaction that already did a plain read.
 *
 * The owner is the actor, or an active advisor chosen by an administrator.
 */
class ReserveUnit
{
    /** Lock wait timeout (also NOWAIT) and deadlock. */
    private const LOCK_WAIT_TIMEOUT = 1205;

    private const DEADLOCK = 1213;

    public function __construct(private ReservationHistory $history) {}

    /**
     * $expectedTerms are the terms the person saw before confirming (the
     * form's plan): if the copy would differ, nothing is saved.
     *
     * @param  array{owner_id?: mixed, client_name?: mixed, client_document_type?: mixed, client_document_number?: mixed, client_phone?: mixed, client_email?: mixed, client_consent?: mixed, amount_received?: mixed, received_on?: mixed}  $input
     * @param  array{agreed_price: int, reservation_amount: int, down_payment_percent: int, down_payment_installments: int, balance_installments: int}|null  $expectedTerms  what the person saw
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Unit $unit, array $input, User $actor, ?array $expectedTerms = null): Reservation
    {
        Gate::forUser($actor)->authorize('create', Reservation::class);

        $ownerId = $this->requestedOwnerId($input['owner_id'] ?? null, $actor);
        $client = $this->validateClient($input);
        $reservedAt = now();

        if ($client['received_on'] > ReservationDeadline::localDate($reservedAt)) {
            throw ValidationException::withMessages(['received_on' => __('The payment date cannot be after the reservation date.')]);
        }

        // Errors are translated inside the transaction: when it is nested,
        // Laravel turns a lock error into a DeadlockException on the way out.
        return DB::transaction(function () use ($unit, $client, $ownerId, $actor, $reservedAt, $expectedTerms): Reservation {
            try {
                return $this->reserve($unit, $client, $ownerId, $actor, $reservedAt, $expectedTerms);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['unit' => __('This unit is already reserved.')]);
            } catch (QueryException $exception) {
                if (in_array((int) ($exception->errorInfo[1] ?? 0), [self::LOCK_WAIT_TIMEOUT, self::DEADLOCK], true)) {
                    throw ValidationException::withMessages(['unit' => __('Another advisor is reserving this unit right now. Try again in a few seconds.')]);
                }

                throw $exception;
            }
        });
    }

    /**
     * The steps inside the transaction. $ownerId is null when the actor
     * reserves for themselves.
     *
     * @param  array{client_name: string, client_document_type: DocumentType, client_document_number: string, client_phone: string, client_email: string|null, amount_received: int, received_on: string}  $client
     * @param  array{agreed_price: int, reservation_amount: int, down_payment_percent: int, down_payment_installments: int, balance_installments: int}|null  $expectedTerms
     *
     * @throws ValidationException
     * @throws QueryException 1205 or 1213 when the unit is locked, 1062 (UniqueConstraintViolationException) when already reserved.
     */
    private function reserve(Unit $unit, array $client, ?int $ownerId, User $actor, CarbonInterface $reservedAt, ?array $expectedTerms): Reservation
    {
        // A safety net in production, where the server waits 50 s.
        DB::statement('SET SESSION innodb_lock_wait_timeout = 3');

        // Not LockUnit: here a 1205 gets its own message (in handle()).
        $locked = Unit::query()->whereKey($unit->id)->lock('for update nowait')->firstOrFail();
        $project = $locked->project;

        if ($locked->status !== UnitStatus::Available) {
            throw ValidationException::withMessages([
                'unit' => __('This unit cannot be reserved: it is :status.', ['status' => mb_strtolower($locked->status->label())]),
            ]);
        }

        if (! $project->hasCompleteSaleTerms()) {
            throw ValidationException::withMessages(['unit' => __('The project does not have complete sale terms yet: it cannot be reserved.')]);
        }

        if ((int) $project->reservation_amount >= $locked->price) {
            throw ValidationException::withMessages(['unit' => __('The project\'s reservation amount is not below this unit\'s price: review the project\'s terms.')]);
        }

        $terms = self::termsFor($locked);

        if ($expectedTerms !== null && $expectedTerms !== $terms) {
            throw ValidationException::withMessages(['unit' => __('The price or the terms changed: review the plan and confirm again.')]);
        }

        $owner = $ownerId === null ? $actor : $this->activeAdvisor($ownerId);

        $this->expirePastDeadline($locked);

        $reservation = new Reservation;
        $reservation->forceFill([
            'unit_id' => $locked->id,
            'user_id' => $owner->id,
            ...$client,
            'client_consent_at' => $reservedAt,
            ...$terms,
            'reserved_at' => $reservedAt,
            'expires_at' => ReservationDeadline::for($reservedAt, $project->reservation_days),
            'status' => ReservationStatus::Active,
        ])->save();

        $this->history->event(
            $reservation,
            ReservationEventType::Created,
            $owner->is($actor)
                ? __('Reservation registered')
                : __('Reservation registered on behalf of :name', ['name' => $owner->name]),
            $actor,
        );

        return $reservation;
    }

    /**
     * The terms a reservation of the unit copies now: its price and its
     * project's sale terms. The form shows the plan of these same values.
     *
     * @return array{agreed_price: int, reservation_amount: int, down_payment_percent: int, down_payment_installments: int, balance_installments: int}
     */
    public static function termsFor(Unit $unit): array
    {
        $project = $unit->project;

        return [
            'agreed_price' => $unit->price,
            'reservation_amount' => (int) $project->reservation_amount,
            'down_payment_percent' => (int) $project->down_payment_percent,
            'down_payment_installments' => (int) $project->down_payment_installments,
            'balance_installments' => (int) $project->balance_installments,
        ];
    }

    /**
     * Marks as expired the unit's active reservations whose deadline passed
     * (at most one), each with a conditional UPDATE by primary key and its
     * event only if the row changed.
     *
     * A plain read, not a locking one: a locking read by unit_id takes gap
     * locks in REPEATABLE READ, and two advisors reserving two different
     * units in the same gap would deadlock on their inserts. It is safe
     * because every write to a unit's reservations first locks the unit,
     * which this transaction already holds; a row missed here would still
     * meet the unique index on active_unit_id.
     */
    private function expirePastDeadline(Unit $unit): void
    {
        $stale = Reservation::query()
            ->where('unit_id', $unit->id)
            ->where('status', ReservationStatus::Active)
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($stale as $reservation) {
            $changed = Reservation::query()
                ->whereKey($reservation->id)
                ->where('status', ReservationStatus::Active)
                ->where('expires_at', '<=', now())
                ->update(['status' => ReservationStatus::Expired, 'updated_at' => now()]);

            if ($changed === 1) {
                $this->history->event($reservation, ReservationEventType::Expired, __('Expired: its deadline passed before a new reservation of the unit.'), null);
            }
        }
    }

    /**
     * The id of the advisor the reservation is for, or null when it is the
     * actor's own. Reserving for someone else is an administrator's ability;
     * the advisor is looked up later, inside the transaction.
     *
     * @throws AuthorizationException
     */
    private function requestedOwnerId(mixed $ownerId, User $actor): ?int
    {
        if ($ownerId === null || $ownerId === '' || (int) $ownerId === $actor->id) {
            return null;
        }

        Gate::forUser($actor)->authorize('reserveForAnother', Reservation::class);

        return is_numeric($ownerId) ? (int) $ownerId : 0;
    }

    /**
     * @throws ValidationException
     */
    private function activeAdvisor(int $id): User
    {
        $owner = User::query()
            ->whereKey($id)
            ->where('role', Role::Advisor)
            ->whereNull('deactivated_at')
            ->first();

        if ($owner === null) {
            throw ValidationException::withMessages(['owner_id' => __('Choose an active advisor.')]);
        }

        return $owner;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{client_name: string, client_document_type: DocumentType, client_document_number: string, client_phone: string, client_email: string|null, amount_received: int, received_on: string}
     *
     * @throws ValidationException
     */
    private function validateClient(array $input): array
    {
        $text = fn (string $key): ?string => is_string($input[$key] ?? null) && trim($input[$key]) !== '' ? trim($input[$key]) : null;

        $data = [
            'client_name' => $text('client_name'),
            'client_document_type' => $input['client_document_type'] ?? null,
            'client_document_number' => ($number = $text('client_document_number')) === null ? null : mb_strtoupper((string) preg_replace('/[\s.]/u', '', $number)),
            'client_phone' => $text('client_phone'),
            'client_email' => $text('client_email'),
            'client_consent' => $input['client_consent'] ?? false,
            'amount_received' => $text('amount_received'),
            'received_on' => $text('received_on'),
        ];

        /** @var array{client_name: string, client_document_type: string, client_document_number: string, client_phone: string, client_email: string|null, amount_received: string, received_on: string} $validated */
        $validated = Validator::make($data, [
            'client_name' => ['required', 'string', 'max:120'],
            'client_document_type' => ['required', Rule::enum(DocumentType::class)],
            'client_document_number' => ['required', 'string', 'regex:/^[A-Z0-9-]{3,20}$/'],
            'client_phone' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value) || ColombianPhone::normalize($value) === null) {
                    $fail(__('Write a Colombian number of 10 digits: a mobile (3…) or a landline (60…).'));
                }
            }],
            'client_email' => ['nullable', 'string', 'email', 'max:254'],
            'client_consent' => ['accepted'],
            'amount_received' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                $pesos = is_string($value) ? MoneyInput::parse($value) : null;

                if ($pesos === null || $pesos < 1) {
                    $fail(__('Write the amount received in whole pesos, greater than 0.'));
                }
            }],
            'received_on' => ['required', 'date_format:Y-m-d'],
        ], [
            'client_document_number.regex' => __('Write the document number with letters, digits or hyphens (3 to 20).'),
            'client_consent.accepted' => __('The client must authorize the processing of their personal data.'),
        ])->validate();

        return [
            'client_name' => $validated['client_name'],
            'client_document_type' => DocumentType::from($validated['client_document_type']),
            'client_document_number' => $validated['client_document_number'],
            'client_phone' => (string) ColombianPhone::normalize($validated['client_phone']),
            'client_email' => $validated['client_email'] === null ? null : mb_strtolower($validated['client_email']),
            'amount_received' => (int) MoneyInput::parse($validated['amount_received']),
            'received_on' => $validated['received_on'],
        ];
    }
}
