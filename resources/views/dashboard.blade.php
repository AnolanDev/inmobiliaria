<x-layouts::app :title="__('Panel')">
    <div class="flex flex-col gap-2">
        <flux:heading size="xl" level="1">{{ __('Hello, :name', ['name' => auth()->user()->name]) }}</flux:heading>
        <flux:text data-test="current-role">{{ __('Your role: :role', ['role' => auth()->user()->role->label()]) }}</flux:text>
    </div>
</x-layouts::app>
