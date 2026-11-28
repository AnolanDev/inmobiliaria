{{-- Minimal landing page. The real public site arrives in Phase 1. --}}
<x-layouts::auth :title="__('Welcome')">
    <div class="flex flex-col gap-6 text-center">
        <x-auth-header :title="config('app.name')" :description="__('Lot sales management')" />

        <flux:button variant="primary" :href="route('login')" class="w-full" wire:navigate>
            {{ __('Log in') }}
        </flux:button>
    </div>
</x-layouts::auth>
