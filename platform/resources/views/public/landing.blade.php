@php
    use App\Filament\Practice\Support\PracticeLang;

    // Sav tekst ide kroz __('ui.*') (7 jezika, UiLocaleTest). Brend iz APP_NAME, ne iz prevoda.
    // Brojke i ordinacije su STVARNE (LandingShowcase, isti uslov vidljivosti kao imenik); sekcija
    // bez podataka se ne prikazuje, nikad "0 ordinacija" ni izmisljeni primjer.
    $brand = (string) config('app.name');
    /** @var array{practices: int, dentists: int, cities: int, featured: list<array<string, mixed>>, popular_cities: list<array{city: string, count: int}>} $showcase */
    $hasPractices = $showcase['practices'] > 0;
    $features = ['search', 'availability', 'verified', 'reviews', 'emergency', 'region'];
@endphp

<x-layouts.public :title="__('ui.landing_hero_title')">

    {{-- ─── Hero ──────────────────────────────────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden bg-white">
        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 -top-40 mx-auto h-[36rem] max-w-5xl rounded-full bg-gradient-to-b from-brand-100/70 via-brand-50/40 to-transparent blur-3xl"></div>

        <div class="relative mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 pt-20 sm:pt-28 pb-16 text-center">
            <p class="text-sm font-semibold tracking-wide text-accent-600">{{ __('ui.landing_eyebrow') }}</p>
            <h1 class="mt-5 text-[2.75rem] leading-[1.04] sm:text-6xl lg:text-7xl font-bold tracking-[-0.035em] text-brand-950 text-balance">
                {{ __('ui.landing_hero_title') }}
                <span class="block bg-gradient-to-r from-brand-600 via-brand-500 to-brand-700 bg-clip-text text-transparent">{{ __('ui.landing_hero_title_accent') }}</span>
            </h1>
            <p class="mx-auto mt-7 max-w-2xl text-lg sm:text-xl leading-relaxed text-stone-500 text-pretty">
                {{ __('ui.landing_hero_body', ['brand' => $brand]) }}
            </p>

            {{-- Pretraga direktno iz heroja: isti parametar kao imenik (`?city=`). --}}
            <form action="{{ url('/ordinacije') }}" method="get" class="mx-auto mt-10 flex max-w-xl items-center gap-2 rounded-2xl bg-white p-2 shadow-[0_0_0_1px_rgba(0,0,0,.06),0_12px_40px_-12px_rgba(13,26,49,.25)] transition focus-within:shadow-[0_0_0_2px_var(--color-brand-500),0_12px_40px_-12px_rgba(13,26,49,.25)]">
                <label for="hero-city" class="sr-only">{{ __('ui.filter_city') }}</label>
                <svg class="ml-3 h-5 w-5 shrink-0 text-stone-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input id="hero-city" name="city" type="text" autocomplete="address-level2"
                       placeholder="{{ __('ui.landing_search_placeholder') }}"
                       class="min-w-0 flex-1 border-0 bg-transparent px-2 py-3 text-base text-brand-950 placeholder:text-stone-400 focus:outline-none focus:ring-0">
                <button type="submit" class="min-h-11 rounded-xl bg-brand-950 px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">
                    {{ __('ui.landing_search_button') }}
                </button>
            </form>

            @if ($showcase['popular_cities'] !== [])
                <div class="mt-5 flex flex-wrap items-center justify-center gap-2 text-sm">
                    <span class="text-stone-400">{{ __('ui.landing_popular_cities') }}</span>
                    @foreach ($showcase['popular_cities'] as $city)
                        <a href="{{ url('/ordinacije').'?city='.urlencode($city['city']) }}"
                           class="rounded-full bg-stone-100 px-3.5 py-1.5 font-medium text-stone-700 transition hover:bg-stone-200">{{ $city['city'] }}</a>
                    @endforeach
                </div>
            @endif

            <a href="{{ route('public.emergency') }}" class="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-red-600 hover:text-red-700">
                <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-60 motion-reduce:hidden"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-red-500"></span></span>
                {{ __('ui.landing_cta_emergency') }} →
            </a>
        </div>

        {{-- Brojke iz imenika --}}
        @if ($hasPractices)
            <div class="relative mx-auto max-w-4xl px-4 pb-20">
                <dl class="grid grid-cols-3 divide-x divide-stone-200 rounded-3xl bg-[#f5f5f7] py-7">
                    @foreach ([['practices', 'landing_stat_practices'], ['dentists', 'landing_stat_dentists'], ['cities', 'landing_stat_cities']] as [$key, $label])
                        <div class="px-3 text-center">
                            <dt class="sr-only">{{ __('ui.'.$label) }}</dt>
                            <dd class="text-3xl sm:text-4xl font-semibold tracking-tight text-brand-950 tabular-nums">{{ $showcase[$key] }}</dd>
                            <dd class="mt-1 text-xs sm:text-sm text-stone-500">{{ __('ui.'.$label) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endif
    </section>

    {{-- ─── Ordinacije na platformi ───────────────────────────────────────────────────────── --}}
    @if ($showcase['featured'] !== [])
        <section class="bg-[#f5f5f7]">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-20 sm:py-24">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="max-w-2xl">
                        <h2 class="text-3xl sm:text-5xl font-bold tracking-[-0.03em] text-brand-950">{{ __('ui.landing_featured_title') }}</h2>
                        <p class="mt-3 text-lg text-stone-500">{{ __('ui.landing_featured_subtitle') }}</p>
                    </div>
                    <a href="{{ url('/ordinacije') }}" class="text-base font-semibold text-brand-600 hover:text-brand-700">{{ __('ui.landing_featured_all') }} →</a>
                </div>

                <div class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($showcase['featured'] as $practice)
                        <a href="{{ url('/ordinacije/'.$practice['slug']) }}"
                           class="group flex flex-col rounded-3xl bg-white p-6 shadow-[0_0_0_1px_rgba(0,0,0,.04),0_2px_6px_rgba(0,0,0,.03)] transition duration-300 hover:-translate-y-0.5 hover:shadow-[0_0_0_1px_rgba(0,0,0,.04),0_20px_40px_-20px_rgba(13,26,49,.25)]">
                            <div class="flex items-start gap-4">
                                <span aria-hidden="true" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-800 text-base font-semibold text-white shadow-sm">{{ $practice['initials'] }}</span>
                                <div class="min-w-0 flex-1">
                                    <h3 class="truncate text-lg font-semibold tracking-tight text-brand-950">{{ $practice['name'] }}</h3>
                                    <p class="text-sm text-stone-500">{{ $practice['city'] }}</p>
                                </div>
                                <svg class="mt-1 h-5 w-5 shrink-0 text-stone-300 transition group-hover:translate-x-0.5 group-hover:text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                            </div>

                            <div class="mt-5 flex flex-wrap items-center gap-2 text-xs font-semibold">
                                @if ($practice['open_now'])
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-700"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>{{ __('ui.open_now') }}</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-stone-100 px-2.5 py-1 text-stone-500"><span class="h-1.5 w-1.5 rounded-full bg-stone-400"></span>{{ __('ui.closed_now') }}</span>
                                @endif
                                @if ($practice['emergency'])
                                    <span class="rounded-full bg-red-50 px-2.5 py-1 text-red-700">{{ __('ui.accepts_emergencies') }}</span>
                                @endif
                            </div>

                            <div class="mt-auto flex items-center justify-between gap-3 border-t border-stone-100 pt-4 mt-6 text-sm text-stone-500">
                                <span>{{ PracticeLang::choice('ui.landing_dentists_count', (int) $practice['dentists']) }}</span>
                                <span class="flex gap-1">
                                    @foreach ($practice['languages'] as $language)
                                        <span class="rounded-md bg-stone-100 px-1.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-stone-600">{{ $language }}</span>
                                    @endforeach
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ─── Kako radi ─────────────────────────────────────────────────────────────────────── --}}
    <section class="bg-white">
        <ol class="mx-auto grid max-w-6xl gap-10 px-4 sm:px-6 lg:px-8 py-20 sm:py-24 sm:grid-cols-3 sm:gap-12">
            @foreach ([1, 2, 3] as $step)
                <li class="border-t border-stone-200 pt-6">
                    <span aria-hidden="true" class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-50 text-sm font-semibold tabular-nums text-brand-700 ring-1 ring-inset ring-brand-100">{{ $step }}</span>
                    <span class="mt-5 block text-xl font-semibold tracking-tight text-brand-950">{{ __('ui.landing_step_'.$step.'_title') }}</span>
                    <span class="mt-2 block text-base leading-relaxed text-stone-500">{{ __('ui.landing_step_'.$step.'_body') }}</span>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- ─── Šta nudimo: bento ─────────────────────────────────────────────────────────────── --}}
    <section id="ponuda" class="bg-[#f5f5f7]">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-20 sm:py-28">
            <div class="mx-auto max-w-3xl text-center">
                <p class="text-sm font-semibold tracking-wide text-accent-600">{{ __('ui.nav_what_we_offer') }}</p>
                <h2 class="mt-3 text-4xl sm:text-5xl font-bold tracking-[-0.03em] text-brand-950 text-balance">{{ __('ui.landing_bento_title') }}</h2>
                <p class="mt-4 text-lg text-stone-500">{{ __('ui.landing_offer_subtitle') }}</p>
            </div>

            <div class="mt-14 grid gap-5 lg:grid-cols-6">
                {{-- Odontogram: karton zub po zub (sinteticki primjer, isti prikaz kao u ordinaciji i portalu) --}}
                <div class="overflow-hidden rounded-3xl bg-white p-8 sm:p-10 lg:col-span-6 shadow-[0_0_0_1px_rgba(0,0,0,.04)]">
                    <div class="grid items-center gap-10 lg:grid-cols-12">
                        <div class="lg:col-span-4">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700"><x-brand-mark class="h-3.5 w-3.5" /> {{ __('ui.landing_teeth_badge') }}</span>
                            <h3 class="mt-4 text-3xl font-bold tracking-[-0.03em] text-brand-950 text-balance">{{ __('ui.landing_teeth_title') }}</h3>
                            <p class="mt-3 text-base leading-relaxed text-stone-500">{{ __('ui.landing_teeth_body') }}</p>
                            <ol class="mt-6 space-y-3" aria-label="{{ __('ui.landing_teeth_timeline') }}">
                                @foreach ([['46', 'implant', '12.06.'], ['26', 'crown', '01.04.'], ['16', 'filling', '12.03.'], ['21', 'crown_planned', '—']] as [$code, $what, $date])
                                    <li class="flex items-center gap-3 text-sm">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-stone-100 font-bold tabular-nums text-brand-950">{{ $code }}</span>
                                        <span class="flex-1 text-stone-700">{{ __('ui.landing_teeth_'.$what) }}</span>
                                        <span class="text-xs tabular-nums text-stone-400">{{ $date }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                        <div class="lg:col-span-8">
                            <div class="overflow-x-auto rounded-2xl bg-[#f8fafc] p-4 ring-1 ring-black/[.04]">
                                <x-odontogram.teeth class="min-w-[640px]" :teeth="\App\Domain\Clinical\Odontogram\OdontogramVisual::demo()" />
                            </div>
                            <div class="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-xs text-stone-500" aria-hidden="true">
                                @foreach (\App\Domain\Clinical\Odontogram\OdontogramFinding::cases() as $item)
                                    <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $item->color() }}"></span>{{ $item->label() }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Dostupnost: najveca plocica, sa prikazom termina --}}
                <div class="overflow-hidden rounded-3xl bg-white p-8 lg:col-span-4 shadow-[0_0_0_1px_rgba(0,0,0,.04)]">
                    <x-feature-icon name="availability" class="h-7 w-7 text-brand-600" />
                    <h3 class="mt-5 text-2xl font-semibold tracking-tight text-brand-950">{{ __('ui.landing_feature_availability_title') }}</h3>
                    <p class="mt-2 max-w-lg text-base leading-relaxed text-stone-500">{{ __('ui.landing_feature_availability_body') }}</p>
                    <div aria-hidden="true" class="mt-8 rounded-2xl bg-stone-50 p-5 ring-1 ring-black/[.03]">
                        <p class="text-xs font-semibold text-stone-400">{{ __('ui.landing_bento_slots_label') }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach (['08:30', '09:15', '10:00', '11:30', '13:00', '14:45', '16:00'] as $i => $slot)
                                <span @class([
                                    'rounded-xl px-3.5 py-2 text-sm font-semibold tabular-nums transition',
                                    'bg-brand-950 text-white shadow-sm' => $i === 2,
                                    'bg-white text-brand-900 ring-1 ring-black/[.06]' => $i !== 2,
                                ])>{{ $slot }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Hitna pomoc --}}
                <a href="{{ route('public.emergency') }}" class="group flex flex-col rounded-3xl bg-gradient-to-br from-red-600 to-red-700 p-8 text-white lg:col-span-2 shadow-[0_18px_36px_-24px_rgba(185,28,28,.55)] transition duration-300 hover:-translate-y-0.5">
                    <x-feature-icon name="emergency" class="h-7 w-7" />
                    <h3 class="mt-5 text-2xl font-semibold tracking-tight">{{ __('ui.landing_feature_emergency_title') }}</h3>
                    <p class="mt-2 text-base leading-relaxed text-white/90">{{ __('ui.landing_feature_emergency_body') }}</p>
                    <span class="mt-auto pt-8 text-sm font-semibold">{{ __('ui.landing_cta_emergency') }} <span aria-hidden="true" class="inline-block transition group-hover:translate-x-0.5">→</span></span>
                </a>

                @foreach (['search', 'verified', 'reviews'] as $feature)
                    <div class="rounded-3xl bg-white p-8 lg:col-span-2 shadow-[0_0_0_1px_rgba(0,0,0,.04)]">
                        <x-feature-icon :name="$feature" class="h-7 w-7 text-brand-600" />
                        <h3 class="mt-5 text-xl font-semibold tracking-tight text-brand-950">{{ __('ui.landing_feature_'.$feature.'_title') }}</h3>
                        <p class="mt-2 text-base leading-relaxed text-stone-500">{{ __('ui.landing_feature_'.$feature.'_body') }}</p>
                    </div>
                @endforeach

                {{-- Privatnost --}}
                <div class="relative overflow-hidden rounded-3xl bg-brand-950 p-8 text-white lg:col-span-3">
                    <div aria-hidden="true" class="pointer-events-none absolute -bottom-24 -right-24 h-64 w-64 rounded-full bg-brand-600/25 blur-3xl"></div>
                    <svg class="h-7 w-7 text-accent-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                    <h3 class="mt-5 text-2xl font-semibold tracking-tight">{{ __('ui.landing_bento_privacy_title') }}</h3>
                    <p class="mt-2 max-w-md text-base leading-relaxed text-brand-200/80">{{ __('ui.landing_bento_privacy_body') }}</p>
                </div>

                {{-- Region i jezici --}}
                <div class="rounded-3xl bg-white p-8 lg:col-span-3 shadow-[0_0_0_1px_rgba(0,0,0,.04)]">
                    <x-feature-icon name="region" class="h-7 w-7 text-brand-600" />
                    <h3 class="mt-5 text-2xl font-semibold tracking-tight text-brand-950">{{ __('ui.landing_feature_region_title') }}</h3>
                    <p class="mt-2 text-base leading-relaxed text-stone-500">{{ __('ui.landing_feature_region_body') }}</p>
                    <div class="mt-6 flex flex-wrap gap-2" aria-hidden="true">
                        @foreach (['Bosanski', 'Српски', 'Srpski', 'Hrvatski', 'Slovenščina', 'Македонски', 'English'] as $language)
                            <span class="rounded-full bg-stone-100 px-3 py-1 text-sm font-medium text-stone-600">{{ $language }}</span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ─── Privatnost: odluke iz ADR-a jednostavnim jezikom (puna stranica /privatnost-i-sigurnost) ─── --}}
    <section class="bg-white">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-20 sm:py-28">
            <div class="grid items-end gap-8 lg:grid-cols-[1.1fr_1fr]">
                <div>
                    <p class="text-sm font-semibold tracking-wide text-accent-600">{{ __('trust.eyebrow') }}</p>
                    <h2 class="mt-3 text-4xl sm:text-5xl font-bold tracking-[-0.03em] text-brand-950">{{ __('trust.landing_title') }}</h2>
                </div>
                <p class="text-lg leading-relaxed text-stone-500">{{ __('trust.landing_body') }}</p>
            </div>
            <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['record', 'audit', 'location', 'eu'] as $key)
                    <div class="rounded-3xl bg-[#f5f5f7] p-6">
                        <h3 class="text-lg font-semibold tracking-tight text-brand-950">{{ __('trust.'.$key.'_t') }}</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-stone-500">{{ __('trust.'.$key.'_b') }}</p>
                    </div>
                @endforeach
            </div>
            <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-3">
                <a href="{{ route('public.trust') }}" class="inline-flex items-center rounded-xl bg-brand-950 px-6 py-3.5 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">{{ __('trust.landing_cta') }} →</a>
                <a href="{{ route('legal.privatnost') }}" class="text-sm font-semibold text-brand-700 hover:text-brand-950">{{ __('ui.legal_privacy') }}</a>
                <a href="{{ route('legal.uslovi') }}" class="text-sm font-semibold text-brand-700 hover:text-brand-950">{{ __('ui.legal_terms') }}</a>
            </div>
        </div>
    </section>

    {{-- ─── Za ordinacije ─────────────────────────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden bg-brand-950">
        <div aria-hidden="true" class="pointer-events-none absolute -right-40 -top-40 h-[32rem] w-[32rem] rounded-full bg-brand-600/30 blur-3xl"></div>
        <div class="relative mx-auto grid max-w-7xl items-center gap-14 px-4 sm:px-6 lg:px-8 py-20 sm:py-28 lg:grid-cols-2">
            <div>
                <p class="text-sm font-semibold tracking-wide text-accent-300">{{ __('ui.landing_practice_eyebrow') }}</p>
                <h2 class="mt-3 text-4xl sm:text-5xl font-bold tracking-[-0.03em] text-white">{{ __('ui.landing_run_practice') }}</h2>
                <p class="mt-5 max-w-lg text-lg leading-relaxed text-brand-200/80">{{ __('ui.landing_practice_body') }}</p>
                <ul class="mt-8 space-y-3">
                    @foreach ([1, 2, 3, 4] as $point)
                        <li class="flex items-center gap-3 text-base text-white/90">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-white/10 text-accent-300" aria-hidden="true">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                            </span>
                            {{ __('ui.landing_practice_point_'.$point) }}
                        </li>
                    @endforeach
                </ul>
                <div class="mt-10 flex flex-wrap gap-3">
                    <a href="{{ url('/za-ordinacije') }}" class="inline-flex items-center rounded-xl bg-white px-6 py-3.5 text-base font-semibold text-brand-950 transition hover:bg-brand-50 active:scale-[.98]">
                        {{ __('ui.nav_for_practices') }} →
                    </a>
                    <a href="{{ url('/practice/login') }}" class="inline-flex items-center rounded-xl px-6 py-3.5 text-base font-semibold text-white ring-1 ring-white/25 transition hover:bg-white/10">
                        {{ __('ui.landing_staff_login_cta') }}
                    </a>
                </div>
            </div>

            {{-- Prikaz kalendara iz panela (staticna ilustracija istog vizuelnog jezika). --}}
            <div aria-hidden="true" class="rounded-[1.75rem] bg-white/[.06] p-3 ring-1 ring-white/10 backdrop-blur">
                <div class="rounded-2xl bg-[#f5f5f7] p-4 shadow-2xl">
                    <div class="flex items-center justify-between">
                        <span class="text-lg font-bold tracking-tight text-brand-950">{{ __('ui.landing_mock_today') }}</span>
                        <span class="flex gap-1 rounded-lg bg-black/[.06] p-0.5 text-[11px] font-semibold"><span class="rounded-md bg-white px-2 py-0.5 shadow-sm">D</span><span class="px-2 py-0.5 text-stone-500">7</span></span>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        @foreach ([[['08:30', 'Amar H.', 'blue', 48], ['09:30', 'Sara K.', 'green', 64], ['11:00', 'Emir M.', 'blue', 48]], [['09:00', 'Lejla B.', 'teal', 56], ['10:30', 'Zahtjev', 'orange', 40], ['12:00', 'Nikola P.', 'blue', 56]]] as $column)
                            <div class="space-y-2 rounded-xl bg-white p-2 ring-1 ring-black/[.04]">
                                @foreach ($column as [$time, $who, $tone, $height])
                                    @php
                                        $tones = ['blue' => 'bg-blue-50 text-blue-800 shadow-[inset_3px_0_0_#007aff]', 'green' => 'bg-emerald-50 text-emerald-800 shadow-[inset_3px_0_0_#34c759]', 'teal' => 'bg-cyan-50 text-cyan-800 shadow-[inset_3px_0_0_#30b0c7]', 'orange' => 'bg-amber-50 text-amber-800 shadow-[inset_3px_0_0_#ff9500]'];
                                    @endphp
                                    <div class="rounded-lg px-2.5 py-1.5 text-[11px] leading-4 {{ $tones[$tone] }}" style="height: {{ $height }}px">
                                        <span class="font-semibold tabular-nums">{{ $time }}</span> <span class="font-semibold text-brand-950">{{ $who }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

</x-layouts.public>
