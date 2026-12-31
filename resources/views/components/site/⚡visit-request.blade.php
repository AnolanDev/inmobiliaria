<?php

use App\Actions\Leads\SubmitVisitRequest;
use App\Enums\VisitPreference;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * "Agende su visita": the visit request form of the project and unit
 * pages. Without a project (the home page) it offers the published
 * projects. It only exists while a privacy policy is published: the
 * visitor accepts the version in force when the form opened, and a newer
 * one makes them accept again.
 *
 * On the project and unit pages it sits on a night background (onNight):
 * white texts, white fields, the links in light green and the errors on a
 * white tag, so all of them keep their contrast.
 *
 * Spam: a hidden field and a minimum time to fill it (the opening time is
 * locked, the browser cannot change it). Both drop the request silently
 * and the visitor sees the same thanks. The action limits requests per
 * visitor.
 */
new class extends Component {
    #[Locked]
    public ?int $projectId = null;

    #[Locked]
    public ?int $unitId = null;

    #[Locked]
    public ?int $privacyPolicyId = null;

    #[Locked]
    public int $openedAt = 0;

    #[Locked]
    public bool $onNight = false;

    public string $chosenProjectId = '';

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $preference = '';

    public string $message = '';

    public bool $acceptsPrivacyPolicy = false;

    /** The hidden field: people never see it, so they leave it empty. */
    public string $website = '';

    public bool $sent = false;

    public function mount(?int $projectId = null, ?int $unitId = null, bool $onNight = false): void
    {
        $this->onNight = $onNight;
        $this->projectId = $projectId;
        $this->unitId = $projectId === null ? null : $unitId;
        $this->privacyPolicyId = PrivacyPolicy::current()?->id;
        $this->openedAt = now()->getTimestamp();
    }

    public function send(SubmitVisitRequest $submitVisitRequest): void
    {
        $this->resetErrorBag();

        if ($this->website !== '' || now()->getTimestamp() - $this->openedAt < config()->integer('leads.min_seconds_to_submit')) {
            $this->thank();

            return;
        }

        try {
            $submitVisitRequest->handle([
                'project_id' => $this->projectId ?? $this->chosenProjectId,
                'unit_id' => $this->unitId,
                'name' => $this->name,
                'phone' => $this->phone,
                'email' => $this->email,
                'preference' => $this->preference,
                'message' => $this->message,
                'accepts_privacy_policy' => $this->acceptsPrivacyPolicy,
                'privacy_policy_id' => $this->privacyPolicyId,
            ], (string) request()->ip());
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            // The form names the fields in camel case.
            foreach (['project_id' => 'chosenProjectId', 'accepts_privacy_policy' => 'acceptsPrivacyPolicy'] as $from => $to) {
                if (isset($errors[$from])) {
                    $errors[$to] = $errors[$from];
                    unset($errors[$from]);
                }
            }

            // A newer policy: the visitor reads it and accepts it again.
            if (isset($errors['acceptsPrivacyPolicy']) && PrivacyPolicy::current()?->id !== $this->privacyPolicyId) {
                $this->privacyPolicyId = PrivacyPolicy::current()?->id;
                $this->acceptsPrivacyPolicy = false;
            }

            throw ValidationException::withMessages($errors);
        }

        $this->thank();
    }

    /**
     * Published projects, for the form without a project.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return $this->projectId === null
            ? Project::forPublicSite()->select(['projects.id', 'projects.name'])->orderBy('projects.name')->get()
            : new Collection;
    }

    public function render(): View
    {
        return $this->view();
    }

    private function thank(): void
    {
        $this->reset('name', 'phone', 'email', 'preference', 'message', 'acceptsPrivacyPolicy', 'website', 'chosenProjectId');
        $this->sent = true;
    }
}; ?>

@php
    $fieldClasses = 'min-h-12 w-full rounded-xl border border-field bg-white px-3 text-night focus:border-dream focus:outline-none focus:ring-[3px] focus:ring-sprout';
    $labelClasses = $onNight ? 'text-sm font-bold text-white' : 'text-sm font-bold text-night';
    $errorClasses = $onNight ? 'justify-self-start rounded-md bg-white px-2 py-1 text-sm font-bold text-danger' : 'text-sm font-bold text-danger';
    $linkClasses = $onNight ? 'font-bold text-sprout underline' : 'font-bold text-dream underline';
@endphp

<div>
    {{-- Only with a published policy and, without a project of its own, with published projects to choose. --}}
    @if ($privacyPolicyId !== null && ($projectId !== null || $this->projects->isNotEmpty()))
        <section id="agendar-visita" @class(['scroll-mt-6 p-6', 'rounded-[28px] bg-night text-white sm:p-8' => $onNight, 'rounded-[20px] border border-line bg-white text-night' => ! $onNight]) aria-labelledby="visit-request-{{ $this->getId() }}" data-test="visit-request">
            <h2 id="visit-request-{{ $this->getId() }}" @class(['font-display text-2xl font-extrabold', 'text-white' => $onNight, 'text-night' => ! $onNight])>{{ __('Schedule your visit') }}</h2>

            @if ($sent)
                <div class="mt-4 space-y-3" role="status" data-test="visit-request-thanks">
                    <p class="font-bold">{{ __('Thank you! We received your request.') }}</p>
                    <p @class(['text-white/80' => $onNight, 'text-muted' => ! $onNight])>{{ __('An advisor will contact you soon to agree on the visit.') }}</p>
                    <button type="button" wire:click="$set('sent', false)" class="{{ $linkClasses }}">{{ __('Send another request') }}</button>
                </div>
            @else
                <p @class(['mt-2', 'text-white/80' => $onNight, 'text-muted' => ! $onNight])>{{ __('Leave your details and an advisor will call you to agree on the day.') }}</p>

                <form wire:submit="send" class="mt-4 grid gap-4" novalidate>
                    @if ($projectId === null)
                        <x-site.select id="visit-project-{{ $this->getId() }}" :label="__('Project')" :label-class="$labelClasses" wire:model="chosenProjectId">
                            <option value="">{{ __('Choose a project') }}</option>
                            @foreach ($this->projects as $option)
                                <option value="{{ $option->id }}" wire:key="visit-project-{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </x-site.select>
                        @error('chosenProjectId') <p class="{{ $errorClasses }}">{{ $message }}</p> @enderror
                    @endif

                    <div class="grid gap-1.5">
                        <label for="visit-name-{{ $this->getId() }}" class="{{ $labelClasses }}">{{ __('Name') }}</label>
                        <input id="visit-name-{{ $this->getId() }}" type="text" wire:model="name" autocomplete="name" maxlength="{{ SubmitVisitRequest::NAME_MAX_LENGTH }}" required class="{{ $fieldClasses }}" />
                        @error('name') <p class="{{ $errorClasses }}">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-1.5">
                        <label for="visit-phone-{{ $this->getId() }}" class="{{ $labelClasses }}">{{ __('Mobile') }}</label>
                        <input id="visit-phone-{{ $this->getId() }}" type="tel" wire:model="phone" autocomplete="tel-national" inputmode="tel" placeholder="300 123 4567" required class="{{ $fieldClasses }}" />
                        @error('phone') <p class="{{ $errorClasses }}">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-1.5">
                        <label for="visit-email-{{ $this->getId() }}" class="{{ $labelClasses }}">{{ __('E-mail (optional)') }}</label>
                        <input id="visit-email-{{ $this->getId() }}" type="email" wire:model="email" autocomplete="email" maxlength="254" class="{{ $fieldClasses }}" />
                        @error('email') <p class="{{ $errorClasses }}">{{ $message }}</p> @enderror
                    </div>

                    <x-site.select id="visit-preference-{{ $this->getId() }}" :label="__('When would you like to visit?')" :label-class="$labelClasses" wire:model="preference">
                        <option value="">{{ __('Choose an option') }}</option>
                        @foreach (VisitPreference::options() as $value => $label)
                            <option value="{{ $value }}" wire:key="visit-preference-{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-site.select>
                    @error('preference') <p class="{{ $errorClasses }}">{{ $message }}</p> @enderror

                    <div class="grid gap-1.5">
                        <label for="visit-message-{{ $this->getId() }}" class="{{ $labelClasses }}">{{ __('Message (optional)') }}</label>
                        <textarea id="visit-message-{{ $this->getId() }}" wire:model="message" rows="3" maxlength="{{ SubmitVisitRequest::MESSAGE_MAX_LENGTH }}" class="{{ $fieldClasses }} py-2"></textarea>
                        @error('message') <p class="{{ $errorClasses }}">{{ $message }}</p> @enderror
                    </div>

                    {{-- Hidden from people (and from screen readers); bots fill it. --}}
                    <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                        <label for="visit-website-{{ $this->getId() }}">{{ __('Website') }}</label>
                        <input id="visit-website-{{ $this->getId() }}" type="text" wire:model="website" tabindex="-1" autocomplete="off" />
                    </div>

                    <div class="grid gap-1.5">
                        <label @class(['flex items-start gap-3 text-sm', 'text-white' => $onNight, 'text-night' => ! $onNight])>
                            <input type="checkbox" wire:model="acceptsPrivacyPolicy" class="mt-0.5 size-5 shrink-0 accent-dream" data-test="visit-consent" />
                            <span>
                                {{ __('I authorize the processing of my personal data according to the') }}
                                <a href="{{ route('site.privacy-policy') }}" target="_blank" class="{{ $linkClasses }}">{{ __('Data processing policy') }}</a>.
                            </span>
                        </label>
                        @error('acceptsPrivacyPolicy') <p class="{{ $errorClasses }}">{{ $message }}</p> @enderror
                    </div>

                    @error('form') <p class="{{ $errorClasses }}" role="alert">{{ $message }}</p> @enderror

                    <x-site.button type="submit" :variant="$onNight ? 'light' : 'primary'" class="w-full" wire:loading.attr="disabled" data-test="visit-request-submit">{{ __('Request a visit') }}</x-site.button>
                </form>
            @endif
        </section>
    @endif
</div>
