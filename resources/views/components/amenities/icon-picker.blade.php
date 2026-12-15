@props(['model'])

{{-- The curated amenity icons as a grid of radio buttons bound to the Livewire property $model. --}}
<flux:field>
    <flux:label>{{ __('Icon') }}</flux:label>
    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4" role="radiogroup" data-test="icon-choices">
        @foreach (\App\Enums\AmenityIcon::cases() as $choice)
            <label
                wire:key="icon-{{ $choice->value }}"
                class="flex cursor-pointer flex-col items-center gap-1 rounded-lg border border-zinc-200 p-2 text-zinc-600 has-[:checked]:border-zinc-800 has-[:checked]:bg-zinc-100 has-[:checked]:text-zinc-900 has-[:focus-visible]:ring-2 dark:border-zinc-700 dark:text-zinc-300 dark:has-[:checked]:border-white dark:has-[:checked]:bg-zinc-700 dark:has-[:checked]:text-white"
            >
                <input type="radio" wire:model="{{ $model }}" value="{{ $choice->value }}" class="sr-only" />
                <flux:icon :icon="$choice->value" />
                <span class="text-center text-xs">{{ $choice->label() }}</span>
            </label>
        @endforeach
    </div>
    <flux:error :name="$model" />
</flux:field>
