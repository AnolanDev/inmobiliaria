<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? __($title).' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
{{--
    The panel is light by default. Flux falls back to "system" when nothing is
    stored and also stores nothing once someone picks "system", so a separate
    key remembers that choice; without either, the panel starts light.
--}}
<script>
    (() => {
        const applyAppearance = window.Flux.applyAppearance
        const remember = callback => { try { callback(window.localStorage) } catch {} }

        window.Flux.applyAppearance = appearance => {
            remember(storage => appearance === 'system'
                ? storage.setItem('panel.appearance.system', '1')
                : storage.removeItem('panel.appearance.system'))
            applyAppearance(appearance)
        }

        let chosen = null
        remember(storage => chosen = storage.getItem('flux.appearance') ?? storage.getItem('panel.appearance.system'))

        if (chosen === null) {
            applyAppearance('light')
        }
    })()
</script>
