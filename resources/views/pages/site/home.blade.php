<x-layouts::site :catalog="true" :general-whatsapp="true">
    <livewire:site.project-catalog :per-page="9" :home="true" />

    <x-site.trust-figures />

    <section id="como-comprar" class="scroll-mt-4 bg-sand" aria-labelledby="how-to-buy">
        <x-site.container class="py-14">
            <h2 id="how-to-buy" class="font-display text-3xl font-black text-earth">{{ __('Buying is this easy') }}</h2>

            <ol class="mt-8 grid gap-6 md:grid-cols-3">
                @foreach ([
                    [__('Choose your project'), __('Explore the projects and their available units, with their price and payment plan.')],
                    [__('Talk to an advisor'), __('Write on WhatsApp from the project page: an advisor answers your questions and shows you the unit.')],
                    [__('Reserve your unit'), __('With the reservation payment, the unit is held for you while you complete the purchase.')],
                ] as [$step, $text])
                    <li class="rounded-[20px] border border-line bg-white p-6">
                        <span class="flex size-12 items-center justify-center rounded-full bg-dream font-display text-xl font-black text-sprout" aria-hidden="true">{{ $loop->iteration }}</span>
                        <h3 class="mt-4 font-display text-xl font-extrabold text-night">
                            <span class="sr-only">{{ __('Step :number:', ['number' => $loop->iteration]) }}</span>
                            {{ $step }}
                        </h3>
                        <p class="mt-2 text-muted">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>

            <div class="mt-8">
                <x-site.button :href="route('projects.catalog')">{{ __('See the projects') }}</x-site.button>
            </div>
        </x-site.container>
    </section>
</x-layouts::site>
