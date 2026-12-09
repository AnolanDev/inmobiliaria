{{-- Previous / page N of M / next, for the public catalog. --}}
@if ($paginator->hasPages())
    <nav aria-label="{{ __('Pages') }}" class="flex flex-wrap items-center justify-center gap-4">
        @if ($paginator->onFirstPage())
            <span class="inline-flex min-h-12 items-center rounded-full border-2 border-line px-6 font-bold text-muted">{{ __('Previous') }}</span>
        @else
            <x-site.button variant="secondary" wire:click="previousPage('{{ $paginator->getPageName() }}')" x-on:click="$el.closest('section').scrollIntoView()">{{ __('Previous') }}</x-site.button>
        @endif

        <span class="text-muted">{{ __('Page :page of :pages', ['page' => $paginator->currentPage(), 'pages' => $paginator->lastPage()]) }}</span>

        @if ($paginator->hasMorePages())
            <x-site.button variant="secondary" wire:click="nextPage('{{ $paginator->getPageName() }}')" x-on:click="$el.closest('section').scrollIntoView()">{{ __('Next') }}</x-site.button>
        @else
            <span class="inline-flex min-h-12 items-center rounded-full border-2 border-line px-6 font-bold text-muted">{{ __('Next') }}</span>
        @endif
    </nav>
@endif
