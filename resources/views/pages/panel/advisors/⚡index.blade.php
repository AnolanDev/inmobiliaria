<?php

use App\Actions\Advisors\DeleteAdvisor;
use App\Models\Advisor;
use App\Support\ColombianPhone;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/*
 * Advisor profiles. Every role sees them; administrators and editors create
 * and edit; only administrators delete. Contact data reaches the public site
 * only for public profiles.
 */
new #[Title('Advisors')] class extends Component {
    use WithPagination;

    #[Url(as: 'buscar', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Advisor::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function delete(int $advisorId, DeleteAdvisor $deleteAdvisor): void
    {
        $advisor = Advisor::query()->findOrFail($advisorId);
        $this->authorize('delete', $advisor);

        $deleteAdvisor->handle($advisor);
        Flux::toast(variant: 'success', text: __('Advisor deleted.'));
    }

    /**
     * @return LengthAwarePaginator<int, Advisor>
     */
    #[Computed]
    public function advisors(): LengthAwarePaginator
    {
        return Advisor::query()
            ->withCount('projects')
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->inSiteOrder()
            ->paginate(20);
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Advisors') }}</flux:heading>
            <flux:subheading>{{ __('The people who attend the projects. Their contact data appears on the public site only if the profile is public.') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('arrange', \App\Models\Advisor::class)
                <flux:button icon="arrows-up-down" :href="route('advisors.arrange')" wire:navigate data-test="arrange-advisors-button">
                    {{ __('Order on the site') }}
                </flux:button>
            @endcan
            @can('create', \App\Models\Advisor::class)
                <flux:button variant="primary" icon="plus" :href="route('advisors.create')" wire:navigate data-test="new-advisor-button">
                    {{ __('New advisor') }}
                </flux:button>
            @endcan
        </div>
    </div>

    @error('advisor')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" data-test="advisor-error" />
    @enderror

    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name')" class="max-w-sm" />

    <flux:table :paginate="$this->advisors">
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Contact') }}</flux:table.column>
            <flux:table.column>{{ __('Projects') }}</flux:table.column>
            <flux:table.column>{{ __('Public site') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->advisors as $advisor)
                <flux:table.row :key="$advisor->id">
                    <flux:table.cell variant="strong">
                        <div class="flex items-center gap-3">
                            @if ($advisor->photoUrl())
                                <img src="{{ $advisor->photoUrl() }}" alt="" class="size-8 rounded-full object-cover object-top" />
                            @else
                                <flux:avatar size="sm" :name="$advisor->name" />
                            @endif
                            {{ $advisor->name }}
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="space-y-0.5 text-sm">
                            @if ($advisor->phone)
                                <div>{{ ColombianPhone::format($advisor->phone) }}</div>
                            @endif
                            @if ($advisor->whatsapp && $advisor->whatsapp !== $advisor->phone)
                                <div>{{ __('WhatsApp: :number', ['number' => ColombianPhone::format($advisor->whatsapp)]) }}</div>
                            @endif
                            @if ($advisor->email)
                                <div>{{ $advisor->email }}</div>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $advisor->projects_count }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($advisor->is_public)
                            <flux:badge size="sm" color="green">{{ __('Public') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="zinc">{{ __('Not public') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <div class="flex justify-end gap-1">
                            @can('update', $advisor)
                                <flux:button size="sm" variant="ghost" icon="pencil-square" :href="route('advisors.edit', $advisor)" wire:navigate :aria-label="__('Edit')" />
                            @endcan
                            @can('delete', $advisor)
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="trash"
                                    wire:click="delete({{ $advisor->id }})"
                                    wire:confirm="{{ __('Delete the profile of :name? Their contact data and photo are deleted and cannot be recovered.', ['name' => $advisor->name]) }}"
                                    :aria-label="__('Delete')"
                                    data-test="delete-advisor-{{ $advisor->id }}"
                                />
                            @endcan
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5">{{ __('No advisors yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
