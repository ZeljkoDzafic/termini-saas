@php
    $flags = ['BA' => '🇧🇦', 'RS' => '🇷🇸', 'HR' => '🇭🇷', 'ME' => '🇲🇪', 'MK' => '🇲🇰', 'SI' => '🇸🇮'];
    $selectedKnown = collect($cityGroups)->flatMap(fn ($g) => array_column($g['cities'], 'value'))->contains($city);
@endphp

<div class="bg-[#f5f5f7]">
    {{-- ─── Pretraga ─────────────────────────────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden bg-white">
        <div aria-hidden="true" class="pointer-events-none absolute -top-40 left-1/2 h-[30rem] w-[56rem] -translate-x-1/2 rounded-full bg-gradient-to-b from-brand-100/70 via-brand-50/40 to-transparent blur-3xl"></div>
        <div class="relative mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 pt-14 pb-10">
            <h1 class="text-4xl sm:text-5xl font-bold tracking-[-0.04em] text-brand-950">{{ __('ui.directory_title') }}</h1>
            <p class="mt-3 max-w-2xl text-lg text-stone-500">{{ __('ui.directory_lead') }}</p>

            <div class="mt-8 rounded-3xl bg-white p-2 shadow-[0_20px_50px_-25px_rgba(13,26,49,.35)] ring-1 ring-black/[.06]">
                <div class="grid gap-2 md:grid-cols-[1.3fr_1fr_auto]">
                    <label class="relative flex items-center rounded-2xl bg-[#f5f5f7] px-4 transition focus-within:bg-white focus-within:ring-2 focus-within:ring-brand-500/60">
                        <svg class="h-5 w-5 shrink-0 text-stone-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-5.5-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        <span class="sr-only">{{ __('ui.filter_city') }}</span>
                        <select wire:model.live="city" class="w-full appearance-none border-0 bg-transparent py-4 pl-3 pr-8 text-base font-medium text-brand-950 focus:ring-0">
                            <option value="">{{ __('ui.directory_choose_city') }}</option>
                            @if ($city !== '' && ! $selectedKnown)
                                <option value="{{ $city }}">{{ $city }}</option>
                            @endif
                            @foreach ($cityGroups as $group)
                                <optgroup label="{{ ($flags[$group['code']] ?? '') . ' ' . $group['name'] }}">
                                    @foreach ($group['cities'] as $option)
                                        <option value="{{ $option['value'] }}">{{ $option['label'] }}@if ($option['count'] > 0) · {{ $option['count'] }}@endif</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <svg class="pointer-events-none absolute right-4 h-4 w-4 text-stone-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </label>
                    <label class="flex items-center rounded-2xl bg-[#f5f5f7] px-4 transition focus-within:bg-white focus-within:ring-2 focus-within:ring-brand-500/60">
                        <svg class="h-5 w-5 shrink-0 text-stone-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                        <span class="sr-only">{{ __('ui.filter_service') }}</span>
                        <input type="text" wire:model.live.debounce.400ms="service" placeholder="{{ __('ui.filter_service_placeholder') }}" class="w-full border-0 bg-transparent py-4 pl-3 text-base text-brand-950 placeholder:text-stone-400 focus:ring-0">
                    </label>
                    <button type="button" x-data="geolocationButton" @click="useMyLocation"
                            class="flex items-center justify-center gap-2 rounded-2xl bg-brand-950 px-6 py-4 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3"/></svg>
                        {{ __('ui.use_my_location') }}
                    </button>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                @foreach (['openNow' => __('ui.open_now'), 'emergency' => __('ui.accepts_emergencies')] as $prop => $label)
                    <button type="button" wire:click="$toggle('{{ $prop }}')" aria-pressed="{{ $this->{$prop} ? 'true' : 'false' }}"
                            @class(['inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-sm font-semibold ring-1 transition',
                                'bg-brand-950 text-white ring-brand-950' => $this->{$prop},
                                'bg-white text-stone-700 ring-black/10 hover:ring-black/20' => ! $this->{$prop}])>
                        @if ($prop === 'emergency')
                            <svg @class(['h-4 w-4', 'text-red-600' => ! $this->{$prop}]) viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 18v-4.6a5 5 0 0 1 10 0V18"/><path d="M5 18h14M12 3.2v2M4.6 6.4l1.5 1.4M19.4 6.4l-1.5 1.4"/></svg>
                        @else
                            <svg @class(['h-4 w-4', 'text-emerald-600' => ! $this->{$prop}]) viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        @endif
                        {{ $label }}
                    </button>
                @endforeach
                <select wire:model.live="language" aria-label="{{ __('ui.all_languages') }}" class="dh-select min-h-11 rounded-full border-0 bg-white py-2 pl-4 pr-9 text-sm font-semibold text-stone-700 ring-1 ring-black/10 hover:ring-black/20 focus:ring-brand-400">
                    <option value="">{{ __('ui.all_languages') }}</option>
                    @foreach (\App\Support\Languages\LanguageLabel::options() as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
                @if ($resultPage)
                    <select wire:model.live="sort" class="dh-select ml-auto min-h-11 rounded-full border-0 bg-white py-2 pl-4 pr-9 text-sm font-semibold text-stone-700 ring-1 ring-black/10 hover:ring-black/20 focus:ring-brand-400" aria-label="{{ __('ui.sort_by') }}">
                        <option value="relevance">{{ __('ui.sort_relevance') }}</option>
                        <option value="distance">{{ __('ui.sort_distance') }}</option>
                        <option value="rating">{{ __('ui.sort_rating') }}</option>
                    </select>
                @endif
            </div>
            @if ($lat !== null && $lng !== null)
                <p class="mt-3 text-sm text-stone-500">📍 {{ __('ui.searching_by_your_location') }} · <button type="button" wire:click="clearCity" class="font-medium text-brand-700 underline">{{ __('ui.directory_change') }}</button></p>
            @endif
        </div>
    </section>

    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-10" wire:loading.class="opacity-60">
        @if (is_null($resultPage))
            {{-- Bez izabranog grada: gradovi sa ordinacijama, po drzavama --}}
            @if ($popular !== [])
                <h2 class="text-xl font-semibold tracking-tight text-brand-950">{{ __('ui.directory_cities_heading') }}</h2>
                <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (array_slice($popular, 0, 12) as $item)
                        <button type="button" wire:click="chooseCity(@js($item['value']))"
                                class="group flex items-center justify-between rounded-2xl bg-white px-5 py-4 text-left shadow-sm ring-1 ring-black/[.04] transition hover:-translate-y-0.5 hover:shadow-md">
                            <span>
                                <span class="block text-base font-semibold text-brand-950">{{ $flags[$item['country']] ?? '' }} {{ $item['label'] }}</span>
                                <span class="text-sm text-stone-500">{{ \App\Filament\Practice\Support\PracticeLang::choice('ui.directory_practices_count', $item['count']) }}</span>
                            </span>
                            <span class="text-brand-600 transition group-hover:translate-x-0.5">→</span>
                        </button>
                    @endforeach
                </div>
            @endif

            <div class="mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($cityGroups as $group)
                    <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-black/[.04]">
                        <h3 class="flex items-center gap-2 text-base font-semibold text-brand-950"><span class="text-xl">{{ $flags[$group['code']] ?? '' }}</span>{{ $group['name'] }}</h3>
                        <div class="mt-4 flex flex-wrap gap-1.5">
                            @foreach ($group['cities'] as $option)
                                <button type="button" wire:click="chooseCity(@js($option['value']))"
                                        @class(['rounded-full px-3 py-1.5 text-sm transition',
                                            'bg-brand-50 font-semibold text-brand-800 hover:bg-brand-100' => $option['count'] > 0,
                                            'text-stone-500 hover:bg-stone-100' => $option['count'] === 0])>
                                    {{ $option['label'] }}@if ($option['count'] > 0) <span class="text-brand-500">{{ $option['count'] }}</span>@endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @elseif (count($resultPage->items) === 0)
            <div class="rounded-3xl bg-white p-12 text-center shadow-sm ring-1 ring-black/[.04]">
                <p class="text-lg font-semibold text-brand-950">{{ __('ui.directory_no_results') }}</p>
                <button type="button" wire:click="clearCity" class="mt-4 rounded-xl bg-brand-950 px-5 py-2.5 text-sm font-semibold text-white">{{ __('ui.directory_all_cities') }}</button>
            </div>
        @else
            <div class="mb-5 flex items-center justify-between">
                <p class="text-sm text-stone-500"><span class="font-semibold text-brand-950">{{ $resultPage->total }}</span> {{ $resultPage->total === 1 ? __('ui.result_singular') : __('ui.result_plural') }}@if ($city !== '') · {{ $city }}@endif</p>
                <button type="button" wire:click="clearCity" class="text-sm font-medium text-brand-700 hover:underline">{{ __('ui.directory_all_cities') }}</button>
            </div>

            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($resultPage->items as $result)
                    @php
                        $initials = collect(preg_split('/\s+/', trim(preg_replace('/[^\pL\s]/u', ' ', $result->name))))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
                        $profile = $result->publicSlug ? route('public.practice-profile', ['slug' => $result->publicSlug]) : null;
                    @endphp
                    <article class="flex flex-col rounded-3xl bg-white p-6 shadow-sm ring-1 ring-black/[.04] transition hover:-translate-y-0.5 hover:shadow-[0_20px_40px_-20px_rgba(13,26,49,.35)]">
                        <div class="flex items-start gap-4">
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-800 text-base font-bold text-white">{{ $initials ?: '🦷' }}</span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-semibold leading-snug text-brand-950">
                                    @if ($profile)<a href="{{ $profile }}" class="hover:underline">{{ $result->name }}</a>@else{{ $result->name }}@endif
                                </h3>
                                <p class="mt-0.5 text-sm text-stone-500">{{ $result->city }}@if ($result->distanceKm !== null) · {{ number_format($result->distanceKm, 1) }} km @endif</p>
                            </div>
                            @if ($result->sponsored)
                                <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">{{ $result->sponsoredDisclosureLabel ?? 'Sponsored' }}</span>
                            @endif
                        </div>

                        <div class="mt-4 flex flex-wrap gap-1.5 text-xs">
                            @if ($result->openNow)<span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-700"><span aria-hidden="true" class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>{{ __('ui.open_now') }}</span>@endif
                            @if ($result->emergencyCapable)<span class="rounded-full bg-red-50 px-2.5 py-1 font-semibold text-red-700">{{ __('ui.emergency_badge') }}</span>@endif
                            @if ($result->acceptingNewPatients)<span class="rounded-full bg-brand-50 px-2.5 py-1 font-semibold text-brand-800">{{ __('ui.accepting_new_patients') }}</span>@endif
                        </div>

                        @if (! empty($result->languageCodes))
                            <p class="mt-3 text-xs text-stone-500">{{ __('ui.languages_label') }}: {{ collect($result->languageCodes)->map(fn ($code) => \App\Support\Languages\LanguageLabel::forCode($code))->join(', ') }}</p>
                        @endif

                        <div class="mt-auto flex items-center justify-between gap-3 pt-5">
                            <span class="text-sm text-stone-700">
                                @if ($result->reviewsCount > 0)
                                    <span class="text-amber-500">★</span> <b>{{ number_format($result->ratingAverage, 1) }}</b> <span class="text-stone-400">({{ $result->reviewsCount }})</span>
                                @else
                                    <span class="text-stone-400">{{ __('ui.no_reviews') }}</span>
                                @endif
                            </span>
                            @if ($result->publicSlug)
                                <a href="{{ route('public.book', ['slug' => $result->publicSlug]) }}" class="rounded-xl bg-brand-950 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-800">{{ __('ui.book_cta') }}</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            @if ($resultPage->total > $resultPage->perPage)
                @php $totalPages = (int) ceil($resultPage->total / $resultPage->perPage); @endphp
                <div class="mt-10 flex items-center justify-center gap-2">
                    @for ($p = 1; $p <= $totalPages; $p++)
                        <button type="button" wire:click="goToPage({{ $p }})"
                                class="h-10 w-10 rounded-xl text-sm font-semibold transition {{ $p === $resultPage->page ? 'bg-brand-950 text-white' : 'bg-white text-stone-600 ring-1 ring-black/10 hover:bg-stone-50' }}">{{ $p }}</button>
                    @endfor
                </div>
            @endif
        @endif
    </div>
</div>
