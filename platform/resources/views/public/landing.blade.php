@php
    use App\Filament\Practice\Support\PracticeLang;

    // Sav tekst ide kroz __('ui.*') (7 jezika, UiLocaleTest). Brend iz APP_NAME, ne iz prevoda.
    // Brojke i biznise su STVARNE (LandingShowcase, isti uslov vidljivosti kao imenik); sekcija
    // bez podataka se ne prikazuje, nikad "0 biznis" ni izmisljeni primjer.
    $brand = (string) config('app.name');
    /** @var array{practices: int, dentists: int, cities: int, featured: list<array<string, mixed>>, popular_cities: list<array{city: string, count: int}>} $showcase */
    $hasPractices = $showcase['practices'] > 0;
    $features = ['search', 'availability', 'verified', 'reviews', 'reminders', 'region'];
@endphp

<x-layouts.public :title="__('ui.landing_hero_title')">

    {{-- ─── Hero: slotovi su glavni motiv ──────────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden bg-canvas-100">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-16 h-72 w-72 rounded-full bg-brand-200/60 blur-3xl"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -left-24 bottom-0 h-64 w-64 rounded-full bg-accent-200/50 blur-3xl"></div>

        <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-4 sm:px-6 lg:px-8 pt-12 sm:pt-20 pb-16 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
            <div>
                <p class="nt-pill !min-h-9 !text-[13px] text-accent-700"><span class="h-2 w-2 rounded-full bg-accent-500" aria-hidden="true"></span>{{ __('ui.landing_eyebrow') }}</p>
                <h1 class="mt-5 text-[2.6rem] leading-[1.02] sm:text-6xl lg:text-[4.4rem] font-extrabold tracking-[-0.03em] text-brand-950 text-balance">
                    {{ __('ui.landing_hero_title') }}
                    <span class="block text-brand-600">{{ __('ui.landing_hero_title_accent') }}</span>
                </h1>
                <p class="mt-6 max-w-xl text-lg sm:text-xl leading-relaxed text-stone-600 text-pretty">
                    {{ __('ui.landing_hero_body', ['brand' => $brand]) }}
                </p>

                {{-- Pretraga direktno iz heroja: isti parametar kao imenik (`?city=`). --}}
                <form action="{{ url('/biznisi') }}" method="get" class="mt-8 flex max-w-xl items-center gap-2 rounded-full bg-white p-2 pl-5 shadow-[0_0_0_1.5px_var(--color-brand-200),0_18px_40px_-18px_rgba(29,29,74,.35)] transition focus-within:shadow-[0_0_0_3px_var(--color-brand-500),0_18px_40px_-18px_rgba(29,29,74,.35)]">
                    <label for="hero-city" class="sr-only">{{ __('ui.filter_city') }}</label>
                    <svg class="h-5 w-5 shrink-0 text-accent-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-5.500-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    <input id="hero-city" name="city" type="text" autocomplete="address-level2"
                           placeholder="{{ __('ui.landing_search_placeholder') }}"
                           class="min-w-0 flex-1 border-0 bg-transparent px-1 py-3 text-base text-brand-950 placeholder:text-stone-500 focus:outline-none focus:ring-0 focus:shadow-none">
                    <button type="submit" class="nt-cta nt-cta--lg !min-h-12 !px-6">{{ __('ui.landing_search_button') }}</button>
                </form>

                @if ($showcase['popular_cities'] !== [])
                    <div class="mt-5 flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-stone-500">{{ __('ui.landing_popular_cities') }}</span>
                        @foreach ($showcase['popular_cities'] as $city)
                            <a href="{{ url('/biznisi').'?city='.urlencode($city['city']) }}" class="nt-pill">{{ $city['city'] }}</a>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Slot ploca: ilustracija zakazivanja; odabir slota ima "pop" mikro-animaciju. --}}
            <div class="relative mx-auto w-full max-w-md" x-data="{ pick: 3 }">
                <div class="rounded-[2rem] bg-white p-6 shadow-[0_30px_70px_-30px_rgba(29,29,74,.55)] ring-1 ring-black/[.05] sm:p-7">
                    <div class="flex items-center gap-3">
                        <span class="nt-tile__icon !h-12 !w-12 bg-accent-100 text-accent-700"><x-category-icon name="salon" class="h-6 w-6" /></span>
                        <p class="font-display text-xl font-bold tracking-tight text-brand-950">{{ __('ui.slots_free_label') }}</p>
                    </div>
                    <p class="mt-5 text-sm font-semibold text-stone-500">{{ __('ui.slots_pick_label') }}</p>
                    <div class="mt-3 grid grid-cols-3 gap-2.5" role="group" aria-label="{{ __('ui.slots_pick_label') }}">
                        @foreach (['09:00', '09:45', '10:30', '11:15', '13:00', '14:30', '15:15', '16:00', '17:30'] as $i => $slot)
                            <button type="button" class="nt-slot !px-2" :aria-pressed="pick === {{ $i }} ? 'true' : 'false'" x-on:click="pick = {{ $i }}" @if ($i === 3) aria-pressed="true" @endif>{{ $slot }}</button>
                        @endforeach
                    </div>
                    <span class="nt-cta nt-cta--lg mt-6 w-full" aria-hidden="true">{{ __('ui.book_cta') }}</span>
                </div>
                <span aria-hidden="true" class="nt-slot nt-slot--accent absolute -left-3 -top-4 rotate-[-8deg] !min-h-10 shadow-sm">12:00</span>
                <span aria-hidden="true" class="nt-slot absolute -bottom-4 right-6 rotate-[7deg] !min-h-10 shadow-sm">18:00</span>
            </div>
        </div>
    </section>

    {{-- ─── Djelatnosti: krupne obojene plocice ───────────────────────────────────────────── --}}
    <section class="bg-white" id="djelatnosti">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-16 sm:py-20">
            <div class="max-w-2xl">
                <h2 class="text-3xl sm:text-5xl font-extrabold tracking-[-0.025em] text-brand-950">{{ __('ui.landing_cat_title') }}</h2>
                <p class="mt-3 text-lg text-stone-600">{{ __('ui.landing_cat_hint') }}</p>
            </div>
            <ul class="mt-9 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-5">
                @foreach (['salon', 'nails', 'physio', 'massage_spa', 'tattoo', 'fitness', 'pet_grooming', 'tutor', 'general'] as $cat)
                    <li>
                        <a href="{{ url('/biznisi') }}" class="nt-tile h-full" data-cat="{{ $cat }}">
                            <span class="nt-tile__icon"><x-category-icon :name="$cat" class="h-6 w-6" /></span>
                            <span>{{ __('ui.cat_'.$cat) }}</span>
                        </a>
                    </li>
                @endforeach
                <li class="col-span-2 md:col-span-1">
                    <a href="{{ url('/biznisi') }}" class="nt-cta nt-cta--indigo h-full min-h-[8.5rem] w-full !rounded-[1.75rem] text-lg">{{ __('ui.landing_cta_search') }}</a>
                </li>
            </ul>
        </div>
    </section>

    {{-- ─── Biznisi na platformi ───────────────────────────────────────────────────────────── --}}
    @if ($showcase['featured'] !== [])
        <section class="bg-canvas-100">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-16 sm:py-20">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="max-w-2xl">
                        <h2 class="text-3xl sm:text-5xl font-extrabold tracking-[-0.025em] text-brand-950">{{ __('ui.landing_featured_title') }}</h2>
                        <p class="mt-3 text-lg text-stone-600">{{ __('ui.landing_featured_subtitle') }}</p>
                    </div>
                    <a href="{{ url('/biznisi') }}" class="nt-pill">{{ __('ui.landing_featured_all') }}</a>
                </div>

                <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($showcase['featured'] as $i => $practice)
                        <a href="{{ url('/biznisi/'.$practice['slug']) }}" class="nt-card group">
                            <div class="nt-card__cover nt-cover-{{ $i % 6 }}">
                                <span aria-hidden="true" class="nt-card__initials">{{ $practice['initials'] }}</span>
                            </div>
                            <div class="flex flex-1 flex-col px-6 pb-6 pt-9">
                                <h3 class="truncate text-xl font-bold tracking-tight text-brand-950">{{ $practice['name'] }}</h3>
                                <p class="text-sm text-stone-600">{{ $practice['city'] }}</p>
                                <div class="mt-4 flex flex-wrap items-center gap-2 text-xs font-semibold">
                                    @if ($practice['open_now'])
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-800"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>{{ __('ui.open_now') }}</span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-stone-100 px-2.5 py-1 text-stone-600"><span class="h-1.5 w-1.5 rounded-full bg-stone-400"></span>{{ __('ui.closed_now') }}</span>
                                    @endif
                                    @foreach ($practice['languages'] as $language)
                                        <span class="rounded-full bg-stone-100 px-2 py-1 uppercase text-stone-600">{{ $language }}</span>
                                    @endforeach
                                </div>
                                <div class="mt-auto flex items-center justify-between gap-3 pt-6">
                                    <span class="text-sm text-stone-600">{{ PracticeLang::choice('ui.landing_dentists_count', (int) $practice['dentists']) }}</span>
                                    <span class="nt-cta !min-h-10 !px-5 !text-sm">{{ __('ui.book_short') }}</span>
                                </div>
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
    <section id="ponuda" class="bg-canvas-100">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-20 sm:py-28">
            <div class="mx-auto max-w-3xl text-center">
                <p class="text-sm font-semibold tracking-wide text-accent-600">{{ __('ui.nav_what_we_offer') }}</p>
                <h2 class="mt-3 text-4xl sm:text-5xl font-extrabold tracking-[-0.03em] text-brand-950 text-balance">{{ __('ui.landing_bento_title') }}</h2>
                <p class="mt-4 text-lg text-stone-500">{{ __('ui.landing_offer_subtitle') }}</p>
            </div>

            <div class="mt-14 grid gap-5 lg:grid-cols-6">
                {{-- Dostupnost: najveca plocica, sa prikazom termina --}}
                <div class="overflow-hidden rounded-[1.75rem] bg-white p-8 lg:col-span-4 shadow-[0_0_0_1px_rgba(0,0,0,.04)]">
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

                {{-- Podsjetnici preko kanala koje klijenti vec koriste --}}
                <div class="flex flex-col rounded-[1.75rem] bg-brand-700 p-8 text-white lg:col-span-2">
                    <x-feature-icon name="reminders" class="h-7 w-7" />
                    <h3 class="mt-5 text-2xl font-semibold tracking-tight">{{ __('ui.landing_feature_reminders_title') }}</h3>
                    <p class="mt-2 text-base leading-relaxed text-white/90">{{ __('ui.landing_feature_reminders_body') }}</p>
                </div>

                @foreach (['search', 'verified', 'reviews'] as $feature)
                    <div class="rounded-[1.75rem] bg-white p-8 lg:col-span-2 shadow-[0_0_0_1px_rgba(0,0,0,.04)]">
                        <x-feature-icon :name="$feature" class="h-7 w-7 text-brand-600" />
                        <h3 class="mt-5 text-xl font-semibold tracking-tight text-brand-950">{{ __('ui.landing_feature_'.$feature.'_title') }}</h3>
                        <p class="mt-2 text-base leading-relaxed text-stone-500">{{ __('ui.landing_feature_'.$feature.'_body') }}</p>
                    </div>
                @endforeach

                {{-- Privatnost --}}
                <div class="relative overflow-hidden rounded-[1.75rem] bg-brand-950 p-8 text-white lg:col-span-3">
                    <svg class="h-7 w-7 text-accent-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                    <h3 class="mt-5 text-2xl font-semibold tracking-tight">{{ __('ui.landing_bento_privacy_title') }}</h3>
                    <p class="mt-2 max-w-md text-base leading-relaxed text-brand-200/80">{{ __('ui.landing_bento_privacy_body') }}</p>
                </div>

                {{-- Region i jezici --}}
                <div class="rounded-[1.75rem] bg-white p-8 lg:col-span-3 shadow-[0_0_0_1px_rgba(0,0,0,.04)]">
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
                    <h2 class="mt-3 text-4xl sm:text-5xl font-extrabold tracking-[-0.03em] text-brand-950">{{ __('trust.landing_title') }}</h2>
                </div>
                <p class="text-lg leading-relaxed text-stone-500">{{ __('trust.landing_body') }}</p>
            </div>
            <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['record', 'audit', 'location', 'eu'] as $key)
                    <div class="rounded-[1.75rem] bg-canvas-100 p-6">
                        <h3 class="text-lg font-semibold tracking-tight text-brand-950">{{ __('trust.'.$key.'_t') }}</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-stone-500">{{ __('trust.'.$key.'_b') }}</p>
                    </div>
                @endforeach
            </div>
            <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-3">
                <a href="{{ route('public.trust') }}" class="inline-flex items-center rounded-xl bg-brand-600 px-6 py-3.5 text-base font-semibold text-white transition hover:bg-brand-700 active:scale-[.98]">{{ __('trust.landing_cta') }} →</a>
                <a href="{{ route('legal.privatnost') }}" class="text-sm font-semibold text-brand-700 hover:text-brand-950">{{ __('ui.legal_privacy') }}</a>
                <a href="{{ route('legal.uslovi') }}" class="text-sm font-semibold text-brand-700 hover:text-brand-950">{{ __('ui.legal_terms') }}</a>
            </div>
        </div>
    </section>

    {{-- ─── Za biznise ─────────────────────────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden bg-brand-950">
        <div class="relative mx-auto grid max-w-7xl items-center gap-14 px-4 sm:px-6 lg:px-8 py-20 sm:py-28 lg:grid-cols-2">
            <div>
                <p class="text-sm font-semibold tracking-wide text-accent-300">{{ __('ui.landing_practice_eyebrow') }}</p>
                <h2 class="mt-3 text-4xl sm:text-5xl font-extrabold tracking-[-0.03em] text-white">{{ __('ui.landing_run_practice') }}</h2>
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
                    <a href="{{ url('/za-biznise') }}" class="inline-flex items-center rounded-xl bg-white px-6 py-3.5 text-base font-semibold text-brand-950 transition hover:bg-brand-50 active:scale-[.98]">
                        {{ __('ui.nav_for_practices') }} →
                    </a>
                    <a href="{{ url('/practice/login') }}" class="inline-flex items-center rounded-xl px-6 py-3.5 text-base font-semibold text-white ring-1 ring-white/25 transition hover:bg-white/10">
                        {{ __('ui.landing_staff_login_cta') }}
                    </a>
                </div>
            </div>

            {{-- Prikaz kalendara iz panela (staticna ilustracija istog vizuelnog jezika). --}}
            <div aria-hidden="true" class="rounded-[1.75rem] bg-white/[.06] p-3 ring-1 ring-white/10 backdrop-blur">
                <div class="rounded-2xl bg-canvas-100 p-4 shadow-2xl">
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
