{{-- Neutral logo with the app name until the logo and trade name are loaded from the panel (E5b). --}}
<span {{ $attributes->class('inline-flex items-center gap-2') }}>
    <span class="flex size-10 items-center justify-center rounded-xl bg-dream text-white">
        <x-app-logo-icon class="size-6" />
    </span>
    <span class="font-display text-lg font-black">{{ config('app.name') }}</span>
</span>
