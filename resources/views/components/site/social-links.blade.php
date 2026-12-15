{{--
    The company's social networks that have an address (site settings), in
    the order of SocialNetwork: inline SVG icons (Simple Icons, CC0), so
    nothing is asked of the networks until a click; each opens in a new tab
    with its name for screen readers. In the footer, white icons on night;
    on the contact page (withNames), the icon and the network's name on
    white. Nothing without an address. The data-test names carry the given
    prefix (footer-social, footer-social-instagram…).
--}}
@props([
    'links',
    'withNames' => false,
    'test' => 'footer-social',
])

@if ($links !== [])
    <ul {{ $attributes->class(['flex flex-wrap gap-2']) }} aria-label="{{ __('Social networks') }}" data-test="{{ $test }}">
        @foreach ($links as $network => $link)
            <li>
                <a
                    href="{{ $link['url'] }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="{{ __(':network (opens in a new tab)', ['network' => $link['label']]) }}"
                    @class([
                        'flex items-center focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout',
                        'size-12 justify-center rounded-full text-white hover:bg-white/10' => ! $withNames,
                        'min-h-12 gap-2 rounded-full border border-line px-4 font-bold text-night no-underline hover:bg-sand focus-visible:ring-offset-2 focus-visible:ring-offset-night' => $withNames,
                    ])
                    data-test="{{ $test }}-{{ $network }}"
                ><x-dynamic-component :component="'site.social.'.$network" class="size-6 shrink-0" />@if ($withNames)<span aria-hidden="true">{{ $link['label'] }}</span>@endif</a>
            </li>
        @endforeach
    </ul>
@endif
