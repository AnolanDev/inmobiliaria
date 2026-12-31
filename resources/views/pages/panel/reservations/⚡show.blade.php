<?php

use App\Actions\Reservations\ChangeReservationTerms;
use App\Actions\Reservations\ConvertReservation;
use App\Actions\Reservations\ExtendReservation;
use App\Actions\Reservations\ReleaseReservation;
use App\Enums\ReservationEventType;
use App\Models\Reservation;
use App\Models\ReservationExtension;
use App\Models\ReservationTermChange;
use App\Support\Format;
use App\Support\InstallmentPlan;
use App\Support\MoneyInput;
use App\Support\ReservationDeadline;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
 * A reservation: unit, owner, deadline, payment, client's data, agreed
 * terms with their plan, and its history (newest first). Only the owner
 * advisor and administrators open it: the history's notes are free text.
 * The owner releases it; administrators also extend it, convert it into a
 * sale and change its terms. Every action asks for a note and works only
 * on a current reservation.
 *
 * The actions run on their own, never inside a transaction of this page:
 * they lock the unit first (see LockCurrentReservation).
 */
new class extends Component {
    public Reservation $reservation;

    public string $note = '';

    public string $days = '';

    public string $agreed_price = '';

    public string $reservation_amount = '';

    public string $down_payment_percent = '';

    public string $down_payment_installments = '';

    public string $balance_installments = '';

    public function mount(Reservation $reservation): void
    {
        $this->authorize('view', $reservation);
        $this->reservation = $reservation;
    }

    public function startAction(string $action): void
    {
        $this->note = '';
        $this->days = (string) config()->integer('reservations.extensions.max_days');
        $this->fillTerms();
        $this->resetErrorBag();

        Flux::modal(match ($action) {
            'release', 'extend', 'convert', 'change-terms' => $action,
            default => abort(404),
        })->show();
    }

    public function release(ReleaseReservation $releaseReservation): void
    {
        $this->resetErrorBag();

        $releaseReservation->handle($this->reservation, $this->note, $this->actor());

        $this->afterChange('release', __('Reservation released: the unit is available.'));
    }

    public function extend(ExtendReservation $extendReservation): void
    {
        $this->resetErrorBag();

        $extendReservation->handle($this->reservation, $this->days, $this->note, $this->actor());

        $this->afterChange('extend', __('Reservation extended until :date.', ['date' => Format::date($this->reservation->expires_at)]));
    }

    public function convert(ConvertReservation $convertReservation): void
    {
        $this->resetErrorBag();

        $convertReservation->handle($this->reservation, $this->note, $this->actor());

        $this->afterChange('convert', __('Reservation converted into a sale: the unit is sold.'));
    }

    public function changeTerms(ChangeReservationTerms $changeReservationTerms): void
    {
        $this->resetErrorBag();

        $changeReservationTerms->handle($this->reservation, [
            'agreed_price' => $this->agreed_price,
            'reservation_amount' => $this->reservation_amount,
            'down_payment_percent' => $this->down_payment_percent,
            'down_payment_installments' => $this->down_payment_installments,
            'balance_installments' => $this->balance_installments,
        ], $this->note, $this->actor());

        $this->afterChange('change-terms', __('Terms changed.'));
    }

    #[Computed]
    public function plan(): InstallmentPlan
    {
        return $this->reservation->installmentPlan();
    }

    /**
     * What each action allows now (its action checks it again).
     *
     * @return array{release: bool, extend: bool, convert: bool, changeTerms: bool}
     */
    #[Computed]
    public function allowed(): array
    {
        $current = $this->reservation->isCurrent();

        return [
            'release' => $current && Gate::allows('release', $this->reservation),
            'extend' => $current && Gate::allows('extend', $this->reservation)
                && $this->reservation->extensions()->count() < config()->integer('reservations.extensions.max_count'),
            'convert' => $current && Gate::allows('convert', $this->reservation),
            'changeTerms' => $current && Gate::allows('changeTerms', $this->reservation),
        ];
    }

    /**
     * The deadline an extension by the days written would give.
     */
    #[Computed]
    public function extendedDeadline(): ?string
    {
        $days = ctype_digit($this->days) ? (int) $this->days : 0;

        if ($days < 1 || $days > config()->integer('reservations.extensions.max_days')) {
            return null;
        }

        return Format::date(ReservationDeadline::for($this->reservation->expires_at, $days));
    }

    /**
     * The events, newest first. A terms change and an extension also have a
     * row in their own history, written with their event: the n-th event of
     * each kind goes with the n-th row.
     *
     * @return list<array{at: \DateTimeInterface, user: string, title: string, details: list<string>, note: string}>
     */
    #[Computed]
    public function history(): array
    {
        $termChanges = $this->reservation->termChanges()->get()->all();
        $extensions = $this->reservation->extensions()->get()->all();
        $entries = [];

        foreach ($this->reservation->events()->with('user')->get() as $event) {
            $details = match ($event->event) {
                ReservationEventType::TermsChanged => self::termDetails(array_shift($termChanges)),
                ReservationEventType::Extended => self::extensionDetails(array_shift($extensions)),
                default => [],
            };

            $entries[] = [
                'at' => $event->occurred_at,
                'user' => $event->user === null ? __('System') : $event->user->name,
                'title' => $event->event->label(),
                'details' => $details,
                'note' => $event->note,
            ];
        }

        return array_reverse($entries);
    }

    public function render(): View
    {
        return $this->view()->title(__('Reservation of unit :code', ['code' => $this->reservation->unit->code]));
    }

    private function actor(): \App\Models\User
    {
        return Auth::user() ?? abort(403);
    }

    private function fillTerms(): void
    {
        $this->agreed_price = MoneyInput::format($this->reservation->agreed_price);
        $this->reservation_amount = MoneyInput::format($this->reservation->reservation_amount);
        $this->down_payment_percent = (string) $this->reservation->down_payment_percent;
        $this->down_payment_installments = (string) $this->reservation->down_payment_installments;
        $this->balance_installments = (string) $this->reservation->balance_installments;
    }

    private function afterChange(string $modal, string $message): void
    {
        $this->reservation->refresh();
        $this->note = '';
        unset($this->plan, $this->allowed, $this->history);

        Flux::modal($modal)->close();
        Flux::toast(variant: 'success', text: $message);
    }

    /**
     * @return list<string>
     */
    private static function termDetails(?ReservationTermChange $change): array
    {
        if ($change === null) {
            return [];
        }

        $details = [];
        $labels = [
            'agreed_price' => [__('Agreed price'), true],
            'reservation_amount' => [__('Reservation'), true],
            'down_payment_percent' => [__('Down payment (%)'), false],
            'down_payment_installments' => [__('Down payment installments'), false],
            'balance_installments' => [__('Balance installments'), false],
        ];

        foreach ($labels as $term => [$label, $money]) {
            $before = $change->{$term.'_before'};
            $after = $change->{$term.'_after'};

            if ($before !== $after) {
                $details[] = __(':label: :before → :after', [
                    'label' => $label,
                    'before' => $money ? Format::money($before) : $before,
                    'after' => $money ? Format::money($after) : $after,
                ]);
            }
        }

        return $details;
    }

    /**
     * @return list<string>
     */
    private static function extensionDetails(?ReservationExtension $extension): array
    {
        return $extension === null ? [] : [
            trans_choice('Deadline: :before → :after (:count more day)|Deadline: :before → :after (:count more days)', $extension->days, [
                'before' => Format::date($extension->expires_before),
                'after' => Format::date($extension->expires_after),
                'count' => $extension->days,
            ]),
        ];
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    @php($status = $reservation->displayStatus())

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-2">
            <flux:breadcrumbs>
                <flux:breadcrumbs.item :href="route('reservations.index')" wire:navigate>{{ __('Reservations') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ $reservation->unit->code }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">{{ __('Reservation of unit :code', ['code' => $reservation->unit->code]) }}</flux:heading>
            <flux:badge size="sm" :color="$status->color()" data-test="reservation-status">{{ $status->label() }}</flux:badge>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($this->allowed['changeTerms'])
                <flux:button icon="pencil-square" wire:click="startAction('change-terms')" data-test="change-terms-button">{{ __('Change terms') }}</flux:button>
            @endif
            @if ($this->allowed['extend'])
                <flux:button icon="calendar-days" wire:click="startAction('extend')" data-test="extend-button">{{ __('Extend') }}</flux:button>
            @endif
            @if ($this->allowed['release'])
                <flux:button icon="arrow-uturn-left" wire:click="startAction('release')" data-test="release-button">{{ __('Release') }}</flux:button>
            @endif
            @if ($this->allowed['convert'])
                <flux:button variant="primary" icon="check-badge" wire:click="startAction('convert')" data-test="convert-button">{{ __('Convert into a sale') }}</flux:button>
            @endif
        </div>
    </div>

    <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
        <div>
            <dt><flux:text size="sm">{{ __('Unit') }}</flux:text></dt>
            <dd><flux:link :href="route('units.show', $reservation->unit)" wire:navigate>{{ $reservation->unit->code }}</flux:link> · {{ $reservation->unit->project->name }}</dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Advisor') }}</flux:text></dt>
            <dd><flux:heading>{{ $reservation->user->name }}</flux:heading></dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Reserved on') }}</flux:text></dt>
            <dd><flux:heading>{{ Format::dateTime($reservation->reserved_at) }}</flux:heading></dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Deadline') }}</flux:text></dt>
            <dd><flux:heading data-test="reservation-deadline">{{ Format::dateTime($reservation->expires_at) }}</flux:heading></dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Amount received') }}</flux:text></dt>
            <dd><flux:heading>{{ Format::money($reservation->amount_received) }}</flux:heading></dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Payment date') }}</flux:text></dt>
            <dd><flux:heading data-test="payment-date">{{ Format::calendarDate($reservation->received_on) }}</flux:heading></dd>
        </div>
    </dl>

    @can('viewClientData', $reservation)
        <flux:separator />

        <div class="space-y-4" data-test="client-data">
            <flux:heading size="lg">{{ __('Client') }}</flux:heading>
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                <div>
                    <dt><flux:text size="sm">{{ __('Full name') }}</flux:text></dt>
                    <dd><flux:heading>{{ $reservation->client_name }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text size="sm">{{ __('Document') }}</flux:text></dt>
                    <dd><flux:heading>{{ $reservation->client_document_type->label() }} {{ $reservation->client_document_number }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text size="sm">{{ __('Phone') }}</flux:text></dt>
                    <dd><flux:heading>{{ $reservation->client_phone }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text size="sm">{{ __('Email') }}</flux:text></dt>
                    <dd><flux:heading>{{ $reservation->client_email ?? '—' }}</flux:heading></dd>
                </div>
            </dl>
            <flux:text size="sm">{{ __('Authorization to process their data (Ley 1581): :date.', ['date' => Format::dateTime($reservation->client_consent_at)]) }}</flux:text>
        </div>
    @endcan

    <flux:separator />

    <div class="space-y-4" data-test="agreed-terms">
        <flux:heading size="lg">{{ __('Agreed terms') }}</flux:heading>
        <flux:text>
            {{ __('Agreed price: :price. Down payment of :percent%.', ['price' => Format::money($reservation->agreed_price), 'percent' => $reservation->down_payment_percent]) }}
        </flux:text>
        <x-installment-plan :plan="$this->plan" />
    </div>

    <flux:separator />

    <div class="space-y-4">
        <flux:heading size="lg">{{ __('History') }}</flux:heading>

        <ol class="space-y-4" data-test="reservation-history">
            @foreach ($this->history as $entry)
                <li class="border-s-2 border-zinc-200 ps-4 dark:border-zinc-700" wire:key="history-{{ $loop->index }}">
                    <flux:heading>{{ $entry['title'] }}</flux:heading>
                    @foreach ($entry['details'] as $detail)
                        <flux:text size="sm">{{ $detail }}</flux:text>
                    @endforeach
                    <flux:text size="sm" class="mt-1 whitespace-pre-line">{{ $entry['note'] }}</flux:text>
                    <flux:text size="sm" class="text-zinc-500">{{ Format::dateTime($entry['at']) }} · {{ $entry['user'] }}</flux:text>
                </li>
            @endforeach
        </ol>
    </div>

    <flux:modal name="release" class="md:w-96">
        <form wire:submit="release" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Release the reservation') }}</flux:heading>
                <flux:text class="mt-2">{{ __('The unit becomes available again. If money must be returned, explain it in the note: the system does not record it.') }}</flux:text>
            </div>
            @foreach (['unit', 'reservation'] as $errorKey)
                @error($errorKey)
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                @enderror
            @endforeach
            <flux:textarea wire:model="note" :label="__('Note')" :description:trailing="__('Required. It stays in the history.')" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="confirm-release-button">{{ __('Confirm') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="extend" class="md:w-96">
        <form wire:submit="extend" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Extend the reservation') }}</flux:heading>
                <flux:text class="mt-2">
                    {{ trans_choice('Up to :days days per extension and :count extension per reservation.|Up to :days days per extension and :count extensions per reservation.', config('reservations.extensions.max_count'), ['days' => config('reservations.extensions.max_days'), 'count' => config('reservations.extensions.max_count')]) }}
                </flux:text>
            </div>
            @foreach (['unit', 'reservation'] as $errorKey)
                @error($errorKey)
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                @enderror
            @endforeach
            <flux:input wire:model.live.debounce.300ms="days" type="number" min="1" :max="config('reservations.extensions.max_days')" :label="__('Days to add')" required />
            @if ($this->extendedDeadline !== null)
                <flux:text data-test="extended-deadline">{{ __('New deadline: :date at the end of the day.', ['date' => $this->extendedDeadline]) }}</flux:text>
            @endif
            <flux:textarea wire:model="note" :label="__('Note')" :description:trailing="__('Required. It stays in the history.')" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="confirm-extend-button">{{ __('Confirm') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="convert" class="md:w-96">
        <form wire:submit="convert" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Convert into a sale') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Unit :code becomes sold at the agreed price of :price. A sold unit cannot go back to available.', ['code' => $reservation->unit->code, 'price' => Format::money($reservation->agreed_price)]) }}</flux:text>
                <flux:text class="mt-2">{{ __('The note stays in this reservation\'s history. The unit\'s history, which every role sees, only records that it was sold through this reservation.') }}</flux:text>
            </div>
            @foreach (['unit', 'reservation'] as $errorKey)
                @error($errorKey)
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                @enderror
            @endforeach
            <flux:textarea wire:model="note" :label="__('Note')" :description:trailing="__('Required. It stays in the history.')" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="confirm-convert-button">{{ __('Confirm') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="change-terms" class="md:w-[32rem]">
        <form wire:submit="changeTerms" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Change terms') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Negotiated terms of this reservation only: the unit and the project do not change.') }}</flux:text>
            </div>
            @foreach (['unit', 'reservation'] as $errorKey)
                @error($errorKey)
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                @enderror
            @endforeach
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input.group name="agreed_price" :label="__('Agreed price')">
                    <flux:input.group.prefix>$</flux:input.group.prefix>
                    <flux:input wire:model="agreed_price" mask:dynamic="$money($input, ',', '.', 0)" inputmode="numeric" />
                </flux:input.group>
                <flux:input.group name="reservation_amount" :label="__('Reservation')">
                    <flux:input.group.prefix>$</flux:input.group.prefix>
                    <flux:input wire:model="reservation_amount" mask:dynamic="$money($input, ',', '.', 0)" inputmode="numeric" />
                </flux:input.group>
                <flux:input.group name="down_payment_percent" :label="__('Down payment (%)')">
                    <flux:input wire:model="down_payment_percent" type="number" min="1" max="100" />
                    <flux:input.group.suffix>%</flux:input.group.suffix>
                </flux:input.group>
                <flux:input wire:model="down_payment_installments" type="number" min="1" :label="__('Down payment installments')" />
                <flux:input wire:model="balance_installments" type="number" min="1" :label="__('Balance installments')" />
            </div>
            <flux:textarea wire:model="note" :label="__('Note')" :description:trailing="__('Required. It stays in the history.')" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="confirm-change-terms-button">{{ __('Confirm') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
