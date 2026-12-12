<x-layouts.public :title="$profile['name']" :description="'Profil biznisa '.$profile['name'].' u gradu '.($profile['city'] ?? '')" :json-ld="\App\Support\Seo\LocalBusinessJsonLd::for($profile, route('public.practice-profile', ['slug' => $profile['public_slug']]))">

    <div class="border-b border-black/[.05] bg-white">
        @if (! empty($profile['cover_url']))
            <div class="h-48 sm:h-72 w-full overflow-hidden bg-stone-100">
                <img src="{{ $profile['cover_url'] }}" alt="" class="h-full w-full object-cover" fetchpriority="high">
            </div>
        @else
            {{-- Bez fotografije: obojen blok sa slotovima kao uzorkom (boja iz imena, stabilna po biznisu). --}}
            <div aria-hidden="true" class="nt-cover-{{ crc32($profile['name']) % 6 }} relative h-32 w-full overflow-hidden sm:h-44" style="background: var(--cover)">
                <span class="absolute -left-6 top-8 h-12 w-40 rotate-[-8deg] rounded-full bg-white/40"></span>
                <span class="absolute left-44 top-16 h-12 w-24 rotate-[-8deg] rounded-full bg-white/30"></span>
                <span class="absolute right-10 top-6 h-12 w-48 rotate-[-8deg] rounded-full bg-white/40"></span>
            </div>
        @endif
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
            <div class="flex flex-wrap items-start justify-between gap-6">
                <div class="flex items-start gap-5">
                @if (! empty($profile['logo_url']))
                    <img src="{{ $profile['logo_url'] }}" alt="{{ $profile['name'] }}" @class(['h-20 w-20 shrink-0 rounded-2xl bg-white object-contain p-1.5 shadow-sm ring-1 ring-black/5', '-mt-16 ring-4 ring-white shadow-lg' => ! empty($profile['cover_url'])])>
                @else
                    {{-- Bez logotipa: inicijali, isti znak kao na karticama u imeniku i na pocetnoj. --}}
                    <span aria-hidden="true" class="hidden h-20 w-20 shrink-0 items-center justify-center rounded-[1.4rem] bg-brand-600 font-display text-2xl font-bold text-white shadow-sm sm:flex">{{ collect(preg_split('/\s+/', trim(preg_replace('/[^\pL\s]/u', ' ', $profile['name']))))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('') }}</span>
                @endif
                <div>
                    @if ($profile['sponsored'])
                        <span class="inline-flex items-center rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 mb-3">
                            {{ $profile['sponsored_disclosure_label'] ?? 'Sponsored' }}
                        </span>
                    @endif
                    <h1 class="text-4xl sm:text-5xl font-extrabold tracking-[-0.03em] text-brand-950">{{ $profile['name'] }}</h1>
                    <p class="mt-1.5 text-base text-stone-500">
                        {{ collect([$profile['street'], $profile['city'], $profile['municipality']])->filter()->join(', ') }}
                    </p>
                    <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                        @if ($profile['open_now'])
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 font-medium text-emerald-700"><span aria-hidden="true" class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>{{ __('ui.open_now') }}</span>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-stone-100 px-3 py-1 font-medium text-stone-600"><span aria-hidden="true" class="h-1.5 w-1.5 rounded-full bg-stone-400"></span>{{ __('ui.closed_now') }}</span>
                        @endif
                        @if ($profile['accepting_new_patients'])
                            <span class="inline-flex items-center rounded-full bg-brand-50 px-3 py-1 font-medium text-brand-800">{{ __('ui.accepting_new_patients') }}</span>
                        @endif
                        @if ($profile['reviews']['count'] > 0)
                            <span class="inline-flex items-center gap-1 font-medium text-stone-700"><svg class="h-4 w-4 text-amber-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.8l2.5 5.2 5.7.8-4.1 4 1 5.7L10 14.8l-5.1 2.7 1-5.7-4.1-4 5.7-.8z"/></svg> {{ number_format($profile['reviews']['average'], 1) }} <span class="text-stone-400">({{ __('ui.reviews_count', ['count' => $profile['reviews']['count']]) }})</span></span>
                        @endif
                    </div>
                </div>
                </div>
                <div class="flex w-full shrink-0 flex-col gap-3 sm:w-auto sm:items-stretch">
                @if (! empty($tableBooking))
                    <a href="{{ route('public.table-booking', ['slug' => $profile['public_slug']]) }}" class="nt-cta nt-cta--lg">{{ __('tables.public.cta') }}</a>
                @elseif (! empty($profile['services']))
                    <a href="{{ route('public.book', ['slug' => $profile['public_slug']]) }}" class="nt-cta nt-cta--lg">{{ __('ui.book_cta') }}</a>
                @endif
                </div>
            </div>
        </div>
    </div>

    <div class="bg-canvas-100">
    <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 py-12 sm:py-16 grid lg:grid-cols-3 gap-10">

        <div class="lg:col-span-2 space-y-12">

            {{-- O nama --}}
            @if (! empty($profile['description']))
                <section>
                    <h2 class="mb-4 font-display text-3xl font-extrabold tracking-[-0.03em] text-brand-950">{{ __('ui.about_business') }}</h2>
                    <p class="whitespace-pre-line text-[15px] leading-relaxed text-stone-700">{{ $profile['description'] }}</p>
                </section>
            @endif

            {{-- Galerija --}}
            @if (! empty($profile['gallery']))
                <section x-data="{ open: null }">
                    <h2 class="mb-4 font-display text-3xl font-extrabold tracking-[-0.03em] text-brand-950">{{ __('ui.business_gallery') }}</h2>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($profile['gallery'] as $i => $photo)
                            <button type="button" x-on:click="open = {{ $i }}" class="group overflow-hidden rounded-2xl bg-stone-100 focus:outline-none focus:ring-2 focus:ring-brand-600">
                                <img src="{{ $photo['url'] }}" alt="{{ $photo['caption'] ?? '' }}" loading="lazy" width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" class="aspect-[4/3] w-full object-cover transition duration-300 group-hover:scale-[1.03]">
                            </button>
                        @endforeach
                    </div>
                    <div x-cloak x-show="open !== null" x-on:keydown.escape.window="open = null" x-on:click.self="open = null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" role="dialog" aria-modal="true">
                        @foreach ($profile['gallery'] as $i => $photo)
                            <img x-show="open === {{ $i }}" src="{{ $photo['url'] }}" alt="{{ $photo['caption'] ?? '' }}" class="max-h-[85vh] max-w-full rounded-xl" loading="lazy">
                        @endforeach
                        <button type="button" x-on:click="open = null" class="absolute right-4 top-4 flex h-11 w-11 items-center justify-center rounded-full bg-white/90 text-stone-800 backdrop-blur transition hover:bg-white"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg><span class="sr-only">✕</span></button>
                    </div>
                </section>
            @endif

            {{-- Stomatolozi --}}
            @if (! empty($profile['providers']))
                <section>
                    <h2 class="mb-5 font-display text-3xl font-extrabold tracking-[-0.03em] text-brand-950">{{ __('ui.team') }}</h2>
                    <div class="space-y-6">
                        @foreach ($profile['providers'] as $providerIndex => $provider)
                            @php $portraitUrl = $profile['provider_portraits'][$providerIndex] ?? null; @endphp
                            <div class="rounded-[1.75rem] bg-white shadow-[0_0_0_1px_rgba(0,0,0,.05),0_8px_24px_-16px_rgba(29,29,74,.3)] p-6">
                                <div class="flex items-start justify-between gap-4">
                                    <div class="flex items-start gap-4">
                                    @if ($portraitUrl)
                                        <img src="{{ $portraitUrl }}" alt="{{ $provider['display_name'] }}" loading="lazy" class="h-16 w-16 shrink-0 rounded-full object-cover ring-1 ring-black/5">
                                    @else
                                        <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xl font-bold text-brand-700" aria-hidden="true">{{ mb_substr(trim(str_replace(['dr.', 'dr '], '', $provider['display_name'])), 0, 1) }}</span>
                                    @endif
                                    <div>
                                        <h3 class="font-semibold tracking-tight text-brand-950">
                                            {{ $provider['display_name'] }}
                                            @if ($provider['verified_identity'])
                                                <span class="ml-1" title="{{ __('ui.verified_identity') }}"><svg class="inline h-4 w-4 align-[-2px] text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg><span class="sr-only">{{ __('ui.verified_identity') }}</span></span>
                                            @endif
                                        </h3>
                                        @if (! empty($provider['professional_title']))
                                            <p class="text-sm text-stone-500">{{ $provider['professional_title'] }}</p>
                                        @endif
                                    </div>
                                    </div>
                                    @if (! empty($provider['years_experience']))
                                        <span class="shrink-0 text-xs font-medium text-stone-500">{{ __('ui.years_experience', ['years' => $provider['years_experience']]) }}</span>
                                    @endif
                                </div>
                                @if (! empty($provider['short_bio']))
                                    <p class="mt-3 text-sm text-stone-600">{{ $provider['short_bio'] }}</p>
                                @endif
                                @if (! empty($provider['languages']))
                                    <p class="mt-3 text-xs text-stone-500">
                                        {{ __('ui.languages_label') }}:
                                        @foreach ($provider['languages'] as $lang)
                                            <span class="inline-flex items-center gap-1">
                                                {{ \App\Support\Languages\LanguageLabel::forCode($lang['language_code']) }}@if ($lang['verified'])<svg class="inline h-3.5 w-3.5 align-[-2px] text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>@endif{{ !$loop->last ? ',' : '' }}
                                            </span>
                                        @endforeach
                                    </p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Ostali tim: asistenti, tehničari, recepcija i drugi članovi --}}
            @if (! empty($profile['team']))
                <section>
                    <h2 class="mb-5 font-display text-3xl font-extrabold tracking-[-0.03em] text-brand-950">{{ __('ui.practice_team') }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($profile['team'] as $member)
                            <div class="flex items-start gap-4 rounded-[1.75rem] bg-white shadow-[0_0_0_1px_rgba(0,0,0,.05),0_8px_24px_-16px_rgba(29,29,74,.3)] p-5">
                                @if ($member['photo_url'])
                                    <img src="{{ $member['photo_url'] }}" alt="{{ $member['name'] }}" loading="lazy" class="h-14 w-14 shrink-0 rounded-full object-cover ring-1 ring-black/5">
                                @else
                                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-stone-100 text-lg font-bold text-stone-500" aria-hidden="true">{{ mb_substr($member['name'], 0, 1) }}</span>
                                @endif
                                <div>
                                    <p class="font-semibold tracking-tight text-brand-950">{{ $member['name'] }}</p>
                                    <p class="text-sm text-stone-500">{{ $member['title'] ?: __('ui.team_role_'.$member['role']) }}</p>
                                    @if ($member['bio'])
                                        <p class="mt-2 text-sm text-stone-600">{{ $member['bio'] }}</p>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Usluge --}}
            @if (! empty($profile['services']))
                <section>
                    <h2 class="mb-5 font-display text-3xl font-extrabold tracking-[-0.03em] text-brand-950">{{ __('ui.services') }}</h2>
                    <div class="divide-y divide-stone-100 overflow-hidden rounded-[1.75rem] bg-white shadow-[0_0_0_1px_rgba(0,0,0,.05),0_8px_24px_-16px_rgba(29,29,74,.3)]">
                        @foreach ($profile['services'] as $service)
                            <div class="flex items-center justify-between gap-4 px-6 py-4">
                                <div>
                                    <p class="font-medium text-brand-950">{{ $service['name'] }}</p>
                                    @if (! empty($service['category']))
                                        <p class="text-xs text-stone-500">{{ \App\Support\Catalog\ServiceCategory::label($service['category']) }}</p>
                                    @endif
                                </div>
                                @if ($service['price_display'])
                                    <span class="text-sm font-medium text-stone-700 whitespace-nowrap">{{ $service['price_display'] }}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Recenzije --}}
            @if ($profile['reviews']['count'] > 0)
                <section>
                    <h2 class="mb-5 font-display text-3xl font-extrabold tracking-[-0.03em] text-brand-950">{{ __('ui.verified_reviews') }}</h2>
                    <div class="space-y-4">
                        @foreach (array_slice($profile['reviews']['items'], 0, 5) as $review)
                            <div class="rounded-[1.75rem] bg-white shadow-[0_0_0_1px_rgba(0,0,0,.05),0_8px_24px_-16px_rgba(29,29,74,.3)] p-5">
                                <div class="flex items-center gap-1 text-amber-500 text-sm">
                                    @for ($i = 0; $i < max(1, min(5, $review['rating'])); $i++)<svg class="h-4 w-4 text-amber-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.8l2.5 5.2 5.7.8-4.1 4 1 5.7L10 14.8l-5.1 2.7 1-5.7-4.1-4 5.7-.8z"/></svg>@endfor
                                </div>
                                @if ($review['comment'])
                                    <p class="mt-2 text-sm text-stone-600">{{ $review['comment'] }}</p>
                                @endif
                                @if (! empty($review['reply']))
                                    <div class="mt-3 rounded-2xl bg-stone-50 px-4 py-3 text-sm text-stone-600">
                                        <p class="text-xs font-semibold text-stone-500">{{ __('growth.reviews.business_reply') }}</p>
                                        <p class="mt-1">{{ $review['reply'] }}</p>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <div class="space-y-8">
            {{-- Radno vrijeme --}}
            @if (! empty($profile['opening_hours']))
                <div class="rounded-[1.75rem] bg-white shadow-[0_0_0_1px_rgba(0,0,0,.05),0_8px_24px_-16px_rgba(29,29,74,.3)] p-6">
                    <h2 class="mb-4 text-base font-semibold tracking-tight text-brand-950">{{ __('ui.opening_hours') }}</h2>
                    <dl class="space-y-2.5 text-sm">
                        @foreach ($profile['opening_hours'] as $hours)
                            <div class="flex items-center justify-between">
                                <dt class="text-stone-500">{{ __('ui.weekday_'.$hours['weekday']) }}</dt>
                                <dd class="font-medium tabular-nums text-brand-950">{{ substr($hours['opens_at'], 0, 5) }}–{{ substr($hours['closes_at'], 0, 5) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endif

            {{-- Jezici lokacije --}}
            @if (! empty($profile['languages']))
                <div class="rounded-[1.75rem] bg-white shadow-[0_0_0_1px_rgba(0,0,0,.05),0_8px_24px_-16px_rgba(29,29,74,.3)] p-6">
                    <h2 class="mb-4 text-base font-semibold tracking-tight text-brand-950">{{ __('ui.languages_at_location') }}</h2>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($profile['languages'] as $lang)
                            <span class="inline-flex items-center rounded-full bg-stone-100 px-3 py-1 text-xs font-medium text-stone-700">
                                {{ \App\Support\Languages\LanguageLabel::forCode($lang['language_code']) }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif

            <a href="{{ url('/biznisi') }}" class="flex min-h-11 items-center justify-center gap-1.5 rounded-2xl bg-white px-4 py-3 text-sm font-semibold text-brand-700 ring-1 ring-black/[.06] transition hover:bg-stone-50">
                {{ __('ui.back_to_search') }}
            </a>
        </div>
    </div>
    </div>

    @if (! empty($tableBooking))
        <div class="sticky bottom-0 z-30 border-t border-black/[.06] bg-white/90 px-4 py-3 backdrop-blur-xl sm:hidden">
            <a href="{{ route('public.table-booking', ['slug' => $profile['public_slug']]) }}" class="nt-cta nt-cta--lg w-full">{{ __('tables.public.cta') }}</a>
        </div>
    @elseif (! empty($profile['services']))
        <div class="sticky bottom-0 z-30 border-t border-black/[.06] bg-white/90 px-4 py-3 backdrop-blur-xl sm:hidden">
            <a href="{{ route('public.book', ['slug' => $profile['public_slug']]) }}" class="nt-cta nt-cta--lg w-full">{{ __('ui.book_cta') }}</a>
        </div>
    @endif

</x-layouts.public>
