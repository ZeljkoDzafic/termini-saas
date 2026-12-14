@php
    // Ime brenda dolazi ISKLJUCIVO iz APP_NAME (config/app.php) — nigdje u ovom layoutu ne smije
    // stajati zakucano. Ranije je pisalo "DentalHub" na pet mjesta, pa je promjena imena u
    // Coolify env-u bila bez ikakvog efekta na ono sto posjetilac vidi.
    $brand = (string) config('app.name');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' — '.$brand : $brand }}</title>
    <meta name="description" content="{{ $description ?? __('ui.meta_description', ['brand' => $brand]) }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ isset($title) ? $title.' — '.$brand : $brand }}">
    <meta property="og:description" content="{{ $description ?? __('ui.meta_description', ['brand' => $brand]) }}">
    {{-- OG slika po jeziku: public/images/og-nadjitermin-{locale}.png ako postoji (dizajnerski asset), inace zadana. --}}
    <meta property="og:image" content="{{ \App\Support\Seo\OgImage::url(app()->getLocale()) }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    @if (request()->routeIs('home'))
        <x-structured-data />
    @endif
    @isset($head){{ $head }}@endisset
    @isset($jsonLd)
        <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
    @endisset
    @if (! empty($noindex))
        <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="manifest" href="{{ url('/manifest.webmanifest') }}">
    <link rel="icon" href="{{ url('/icons/icon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ url('/icons/favicon-32.png') }}" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ url('/icons/apple-touch-icon.png') }}">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#5b5bd6" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1d1d4a" media="(prefers-color-scheme: dark)">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <script>
        // PWA instalabilnost (manifest + SW). SW namjerno nista ne kesira — vidi public/sw.js.
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
        }
    </script>
</head>
<body class="min-h-screen bg-canvas-100 text-stone-700 antialiased flex flex-col font-sans">
    <a href="#sadrzaj" class="nt-skip">{{ __('ui.skip_to_content') }}</a>

    <header class="sticky top-0 z-40 border-b border-black/[.06] bg-white/80 backdrop-blur-xl backdrop-saturate-150" x-data="{ menu: false }">
        <nav class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-2 px-4 sm:px-6 lg:px-8">
            <a href="{{ url('/') }}" class="flex shrink-0 items-center whitespace-nowrap text-brand-950" aria-label="{{ $brand }}">
                <x-wordmark />
            </a>
            {{-- Puna navigacija tek od xl (1280px): na tabletu bi se tekst lomio u dva reda. --}}
            <div class="hidden xl:flex items-center gap-7 whitespace-nowrap text-sm font-medium text-stone-600">
                <a href="{{ url('/') }}#ponuda" class="transition hover:text-brand-950">{{ __('ui.nav_what_we_offer') }}</a>
                {{-- Trenutna sekcija tamnija (aria-current), kao u Apple globalnoj navigaciji. --}}
                @foreach ([['biznisi*', url('/biznisi'), 'ui.nav_find_practice'], ['za-biznise', url('/za-biznise'), 'ui.nav_for_practices']] as [$pattern, $href, $label])
                    <a href="{{ $href }}" @if (request()->is($pattern)) aria-current="page" @endif @class(['transition hover:text-brand-950', 'text-brand-950' => request()->is($pattern)])>{{ __($label) }}</a>
                @endforeach
                <a href="{{ route('how-it-works') }}" @if (request()->routeIs('how-it-works')) aria-current="page" @endif @class(['transition hover:text-brand-950', 'text-brand-950' => request()->routeIs('how-it-works')])>{{ __('ui.nav_how') }}</a>
            </div>
            <div class="flex min-w-0 items-center gap-1 sm:gap-3">
                <x-locale-switcher />
                {{-- Dvije prijave, namjerno RAZDVOJENE i imenovane po tome KO se prijavljuje, ne
                     po tome gdje vodi. Oba naloga su u istoj `users` tabeli, pa je jedino po
                     cemu posjetilac zna gdje pripada — tekst linka. Pacijent ide na portal
                     (`web` guard), osoblje na Filament panel biznisa. --}}
                <a href="{{ url('/klijent/prijava') }}" class="hidden xl:inline whitespace-nowrap text-sm font-medium text-stone-600 transition hover:text-brand-950">{{ __('ui.nav_patient_login') }}</a>
                <span class="hidden xl:inline text-stone-300" aria-hidden="true">·</span>
                <a href="{{ url('/practice/login') }}" class="hidden xl:inline whitespace-nowrap text-sm font-medium text-stone-600 transition hover:text-brand-950">{{ __('ui.nav_practice_login') }}</a>
                <button type="button" class="xl:hidden inline-flex h-11 w-11 items-center justify-center rounded-full text-stone-700 transition hover:bg-stone-100" x-on:click="menu = ! menu" :aria-expanded="menu" aria-controls="dh-mobile-menu" aria-label="Menu">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path x-show="! menu" d="M4 7h16M4 12h16M4 17h16"/><path x-show="menu" d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
                <a href="{{ url('/biznisi') }}" class="nt-cta nt-cta--indigo !min-h-11 !px-4 sm:!px-6 !text-[13px] sm:!text-sm whitespace-nowrap max-[479px]:!hidden">
                    {{ __('ui.nav_find_appointment') }}
                </a>
            </div>
        </nav>
        <div id="dh-mobile-menu" x-show="menu" x-transition x-cloak class="xl:hidden border-t border-black/[.06] bg-white/95 backdrop-blur-xl" x-on:click.outside="menu = false">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 py-3 grid gap-1 text-base font-medium text-stone-700">
                <a href="{{ url('/') }}#ponuda" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_what_we_offer') }}</a>
                <a href="{{ route('how-it-works') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_how') }}</a>
                <a href="{{ url('/biznisi') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_find_practice') }}</a>
                <a href="{{ url('/za-biznise') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_for_practices') }}</a>
                <div class="my-1 border-t border-stone-200"></div>
                <a href="{{ url('/klijent/prijava') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_patient_login') }}</a>
                <a href="{{ url('/practice/login') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_practice_login') }}</a>
            </div>
        </div>
    </header>

    <main id="sadrzaj" class="flex-1" tabindex="-1">
        {{ $slot }}
    </main>

    <footer class="bg-brand-950 text-brand-200/80 mt-auto">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-14 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <div class="mb-3 text-white">
                    <x-wordmark :dark="true" />
                </div>
                <p class="text-sm leading-relaxed text-brand-200/70">{{ __('ui.footer_tagline') }}</p>
            </div>
            <div>
                <h3 class="text-sm font-semibold text-white mb-3">{{ __('ui.footer_for_patients') }}</h3>
                <ul class="space-y-2 text-sm text-brand-200/70">
                    <li><a href="{{ url('/biznisi') }}" class="hover:text-white transition">{{ __('ui.nav_find_practice') }}</a></li>
                    <li><a href="{{ url('/klijent/prijava') }}" class="hover:text-white transition">{{ __('ui.nav_patient_login') }}</a></li>
                </ul>
            </div>
            <div>
                <h3 class="text-sm font-semibold text-white mb-3">{{ __('ui.footer_for_practices') }}</h3>
                <ul class="space-y-2 text-sm text-brand-200/70">
                    <li><a href="{{ url('/practice/login') }}" class="hover:text-white transition">{{ __('ui.footer_staff_login') }}</a></li>
                    <li><a href="{{ route('public.trust') }}" class="hover:text-white transition">{{ __('trust.nav') }}</a></li>
                    <li><a href="{{ route('how-it-works') }}" class="hover:text-white transition">{{ __('ui.nav_how') }}</a></li>
                    <li><a href="{{ route('contact') }}" class="hover:text-white transition">{{ __('ui.nav_contact') }}</a></li>
                </ul>
            </div>
            <div>
                <h3 class="text-sm font-semibold text-white mb-3">{{ __('ui.footer_emergency_title') }}</h3>
                <p class="text-sm leading-relaxed text-brand-200/70">{{ __('ui.footer_emergency_note') }}</p>
            </div>
        </div>
        <div class="border-t border-white/10 py-6 px-4 text-center text-xs text-brand-200/60">
            <p>© {{ date('Y') }} {{ $brand }} · {{ config('legal.company.legal_name') }} · {{ __('ui.footer_ai_disclaimer') }}</p>
            <p class="mt-2 space-x-3">
                <a href="{{ route('public.trust') }}" class="font-semibold text-brand-100 hover:text-white transition">{{ __('trust.nav') }}</a>
                <a href="{{ route('legal.uslovi') }}" class="hover:text-white transition">{{ __('ui.legal_terms') }}</a>
                <a href="{{ route('legal.privatnost') }}" class="hover:text-white transition">{{ __('ui.legal_privacy') }}</a>
                <a href="{{ route('legal.kolacici') }}" class="hover:text-white transition">{{ __('ui.legal_cookies') }}</a>
                <a href="{{ route('legal.impressum') }}" class="hover:text-white transition">{{ __('ui.legal_impressum') }}</a>
                <a href="{{ route('account-deletion.form') }}" class="hover:text-white transition">{{ __('privacy.footer_link') }}</a>
            </p>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
