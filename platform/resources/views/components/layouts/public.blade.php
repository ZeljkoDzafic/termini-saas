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
    @if (! empty($noindex))
        <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="manifest" href="{{ url('/manifest.webmanifest') }}">
    <link rel="icon" href="{{ url('/icons/icon.svg') }}" type="image/svg+xml">
    <meta name="theme-color" content="#16294a">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <script>
        // PWA instalabilnost (manifest + SW). SW namjerno nista ne kesira — vidi public/sw.js.
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
        }
    </script>
</head>
<body class="min-h-screen bg-canvas-100 text-stone-700 antialiased flex flex-col">

    {{-- AGENTS.md pravilo 8: hitni kontakt je prvo sto se vidi, prije bilo kakvog koraka prijave. --}}
    <a href="{{ route('public.emergency') }}" class="group block bg-red-700 text-white transition hover:bg-red-800">
        <span class="mx-auto flex max-w-7xl items-center justify-center gap-x-2 gap-y-0.5 px-4 py-2 text-[13px] leading-snug sm:text-sm">
            <svg class="h-4 w-4 shrink-0 opacity-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M7 18v-4.6a5 5 0 0 1 10 0V18"/><path d="M5 18h14M12 3.2v2M4.6 6.4l1.5 1.4M19.4 6.4l-1.5 1.4"/>
            </svg>
            {{-- Na telefonu jedan kratak red umjesto dva-tri; puni tekst od sm naviše. --}}
            <span class="font-medium sm:hidden">{{ __('ui.emergency_banner_short') }}</span>
            <span class="hidden font-medium sm:inline">{{ __('ui.emergency_banner_question') }}</span>
            <span class="hidden underline underline-offset-4 decoration-white/40 group-hover:decoration-white sm:inline">{{ __('ui.emergency_banner_link') }}</span>
        </span>
    </a>

    <header class="sticky top-0 z-40 border-b border-black/[.06] bg-white/75 backdrop-blur-xl backdrop-saturate-150" x-data="{ menu: false }">
        <nav class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-2 px-4 sm:px-6 lg:px-8">
            <a href="{{ url('/') }}" class="flex shrink-0 items-center gap-2 sm:gap-2.5 whitespace-nowrap text-[17px] sm:text-lg font-semibold tracking-tight text-brand-950">
                <x-brand-mark class="h-8 w-8 text-brand-700" />
                {{ $brand }}
            </a>
            {{-- Puna navigacija tek od xl (1280px): na tabletu bi se tekst lomio u dva reda. --}}
            <div class="hidden xl:flex items-center gap-7 whitespace-nowrap text-sm font-medium text-stone-600">
                <a href="{{ url('/') }}#ponuda" class="transition hover:text-brand-950">{{ __('ui.nav_what_we_offer') }}</a>
                {{-- Trenutna sekcija tamnija (aria-current), kao u Apple globalnoj navigaciji. --}}
                @foreach ([['ordinacije*', url('/ordinacije'), 'ui.nav_find_practice'], ['hitna-intervencija', route('public.emergency'), 'ui.nav_emergency'], ['za-ordinacije', url('/za-ordinacije'), 'ui.nav_for_practices']] as [$pattern, $href, $label])
                    <a href="{{ $href }}" @if (request()->is($pattern)) aria-current="page" @endif @class(['transition hover:text-brand-950', 'text-brand-950' => request()->is($pattern)])>{{ __($label) }}</a>
                @endforeach
            </div>
            <div class="flex min-w-0 items-center gap-1 sm:gap-3">
                <x-locale-switcher />
                {{-- Dvije prijave, namjerno RAZDVOJENE i imenovane po tome KO se prijavljuje, ne
                     po tome gdje vodi. Oba naloga su u istoj `users` tabeli, pa je jedino po
                     cemu posjetilac zna gdje pripada — tekst linka. Pacijent ide na portal
                     (`web` guard), osoblje na Filament panel ordinacije. --}}
                <a href="{{ url('/pacijent/prijava') }}" class="hidden xl:inline whitespace-nowrap text-sm font-medium text-stone-600 transition hover:text-brand-950">{{ __('ui.nav_patient_login') }}</a>
                <span class="hidden xl:inline text-stone-300" aria-hidden="true">·</span>
                <a href="{{ url('/practice/login') }}" class="hidden xl:inline whitespace-nowrap text-sm font-medium text-stone-600 transition hover:text-brand-950">{{ __('ui.nav_practice_login') }}</a>
                <button type="button" class="xl:hidden inline-flex h-11 w-11 items-center justify-center rounded-full text-stone-700 transition hover:bg-stone-100" x-on:click="menu = ! menu" :aria-expanded="menu" aria-controls="dh-mobile-menu" aria-label="Menu">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path x-show="! menu" d="M4 7h16M4 12h16M4 17h16"/><path x-show="menu" d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
                <a href="{{ url('/ordinacije') }}" class="whitespace-nowrap inline-flex min-h-11 items-center rounded-full bg-brand-950 px-3.5 sm:px-5 text-[13px] sm:text-sm font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">
                    {{ __('ui.nav_find_appointment') }}
                </a>
            </div>
        </nav>
        <div id="dh-mobile-menu" x-show="menu" x-transition x-cloak class="xl:hidden border-t border-black/[.06] bg-white/95 backdrop-blur-xl" x-on:click.outside="menu = false">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 py-3 grid gap-1 text-base font-medium text-stone-700">
                <a href="{{ url('/') }}#ponuda" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_what_we_offer') }}</a>
                <a href="{{ url('/ordinacije') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_find_practice') }}</a>
                <a href="{{ route('public.emergency') }}" class="rounded-lg px-3 py-2.5 text-red-700 hover:bg-red-50">{{ __('ui.nav_emergency') }}</a>
                <a href="{{ url('/za-ordinacije') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_for_practices') }}</a>
                <div class="my-1 border-t border-stone-200"></div>
                <a href="{{ url('/pacijent/prijava') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_patient_login') }}</a>
                <a href="{{ url('/practice/login') }}" class="rounded-lg px-3 py-2.5 hover:bg-stone-100">{{ __('ui.nav_practice_login') }}</a>
            </div>
        </div>
    </header>

    <main class="flex-1">
        {{ $slot }}
    </main>

    <footer class="bg-brand-950 text-brand-200/80 mt-auto">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-14 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <div class="flex items-center gap-2.5 font-semibold text-white mb-3 tracking-tight">
                    <x-brand-mark class="h-7 w-7 text-accent-300" />
                    {{ $brand }}
                </div>
                <p class="text-sm leading-relaxed text-brand-200/70">{{ __('ui.footer_tagline') }}</p>
            </div>
            <div>
                <h3 class="text-sm font-semibold text-white mb-3">{{ __('ui.footer_for_patients') }}</h3>
                <ul class="space-y-2 text-sm text-brand-200/70">
                    <li><a href="{{ url('/ordinacije') }}" class="hover:text-white transition">{{ __('ui.nav_find_practice') }}</a></li>
                    <li><a href="{{ url('/pacijent/prijava') }}" class="hover:text-white transition">{{ __('ui.nav_patient_login') }}</a></li>
                    <li><a href="{{ route('public.emergency') }}" class="hover:text-white transition">{{ __('ui.nav_emergency') }}</a></li>
                </ul>
            </div>
            <div>
                <h3 class="text-sm font-semibold text-white mb-3">{{ __('ui.footer_for_practices') }}</h3>
                <ul class="space-y-2 text-sm text-brand-200/70">
                    <li><a href="{{ url('/practice/login') }}" class="hover:text-white transition">{{ __('ui.footer_staff_login') }}</a></li>
                    <li><a href="{{ route('public.trust') }}" class="hover:text-white transition">{{ __('trust.nav') }}</a></li>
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
            </p>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
