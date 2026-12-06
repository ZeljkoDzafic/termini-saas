@php
    // Privatnost i sigurnost: odluke iz docs/architecture/adr i AGENTS.md, jednostavnim jezikom.
    // Svaka tvrdnja mora odgovarati stvarnom ponasanju sistema; nova tvrdnja tek kad je kod tu.
    $items = [
        ['record', 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21a8 8 0 0 1 16 0', 'from-blue-500 to-indigo-600'],
        ['isolation', 'M4 7c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3Zm0 0v10c0 1.7 3.6 3 8 3s8-1.3 8-3V7M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3', 'from-slate-600 to-slate-800'],
        ['audit', 'M9 12h6m-6 4h6M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z', 'from-violet-500 to-purple-600'],
        ['signed', 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z', 'from-emerald-500 to-teal-600'],
        ['location', 'M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11Zm0-8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM3 3l18 18', 'from-sky-500 to-cyan-600'],
        ['messages', 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z', 'from-amber-500 to-orange-600'],
        ['devices', 'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm4 17h2', 'from-zinc-500 to-zinc-700'],
        ['ai', 'M12 3v3m0 12v3M3 12h3m12 0h3M7 7h10v10H7Z', 'from-fuchsia-500 to-pink-600'],
        ['emergency', 'M12 8v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z', 'from-rose-500 to-red-600'],
        ['eu', 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm-9-9h18M12 3c2.5 2.5 3.8 5.5 3.8 9s-1.3 6.5-3.8 9c-2.5-2.5-3.8-5.5-3.8-9S9.5 5.5 12 3Z', 'from-blue-600 to-blue-800'],
    ];
    $legal = [
        ['legal.uslovi', 'ui.legal_terms'],
        ['legal.privatnost', 'ui.legal_privacy'],
        ['legal.kolacici', 'ui.legal_cookies'],
        ['legal.impressum', 'ui.legal_impressum'],
    ];
@endphp

<x-layouts.public :title="__('trust.title')" :description="__('trust.intro')">
    <section class="relative overflow-hidden bg-white">
        <div aria-hidden="true" class="pointer-events-none absolute -top-48 left-1/2 h-[36rem] w-[60rem] -translate-x-1/2 rounded-full bg-gradient-to-b from-brand-100/80 via-brand-50/40 to-transparent blur-3xl"></div>
        <div class="relative mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 pt-20 pb-14 sm:pt-28 text-center">
            <p class="text-sm font-semibold tracking-wide text-accent-600">{{ __('trust.eyebrow') }}</p>
            <h1 class="mt-4 text-5xl sm:text-7xl font-bold tracking-[-0.045em] text-brand-950 text-balance">{{ __('trust.title') }}</h1>
            <p class="mx-auto mt-6 max-w-2xl text-lg sm:text-xl leading-relaxed text-stone-500">{{ __('trust.intro') }}</p>
        </div>
    </section>

    <section class="bg-white">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 pb-24">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($items as [$key, $path, $gradient])
                    <article @class(['rounded-3xl p-8', 'bg-[#f5f5f7]' => ! $loop->last, 'bg-gradient-to-br from-brand-50 to-[#f5f5f7] sm:col-span-2 lg:col-span-3 lg:flex lg:items-center lg:gap-8' => $loop->last]) data-trust="{{ $key }}">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br {{ $gradient }} text-white shadow-lg">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                        </span>
                        <div @class(['lg:mt-0' => $loop->last])>
                            <h2 @class(['mt-6 text-xl font-semibold tracking-tight text-brand-950', 'lg:mt-0' => $loop->last])>{{ __('trust.'.$key.'_t') }}</h2>
                            <p class="mt-2 text-base leading-relaxed text-stone-500">{{ __('trust.'.$key.'_b') }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="bg-brand-950">
        <div class="mx-auto grid max-w-6xl gap-12 px-4 sm:px-6 lg:px-8 py-24 lg:grid-cols-2">
            <div>
                <h2 class="text-4xl font-bold tracking-[-0.04em] text-white">{{ __('trust.rights_title') }}</h2>
                <ul class="mt-8 space-y-4">
                    @foreach ([1, 2, 3, 4] as $n)
                        <li class="flex gap-3 text-lg text-white/85"><span class="mt-1 text-accent-300" aria-hidden="true">✓</span>{{ __('trust.rights_'.$n) }}</li>
                    @endforeach
                </ul>
                <div class="mt-10 flex flex-wrap gap-3">
                    <a href="{{ route('patient.portal') }}" class="rounded-xl bg-white px-5 py-3 text-sm font-semibold text-brand-950 hover:bg-brand-50">{{ __('ui.nav_patient_login') }}</a>
                </div>
            </div>
            <div>
                <h2 class="text-4xl font-bold tracking-[-0.04em] text-white">{{ __('trust.legal_title') }}</h2>
                <div class="mt-8 grid gap-3 sm:grid-cols-2">
                    @foreach ($legal as [$route, $label])
                        <a href="{{ route($route) }}" class="flex items-center justify-between rounded-2xl bg-white/[.06] px-5 py-4 text-base font-semibold text-white ring-1 ring-white/10 transition hover:bg-white/10">{{ __($label) }} <span aria-hidden="true">→</span></a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="bg-[#f5f5f7]">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 py-20">
            <details class="group rounded-3xl bg-white p-8 ring-1 ring-black/[.04] open:shadow-sm" id="tehnicke-odluke">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-xl font-semibold text-brand-950">
                    {{ __('trust.tech_title') }}
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-stone-100 text-stone-500 transition group-open:rotate-45">+</span>
                </summary>
                <p class="mt-4 text-base text-stone-500">{{ __('trust.tech_intro') }}</p>
                <ol class="mt-6 space-y-3">
                    @foreach (range(1, 8) as $n)
                        <li class="flex gap-4 text-[15px] leading-relaxed text-stone-700"><span class="font-mono text-sm font-semibold text-brand-600 tabular-nums">{{ sprintf('%02d', $n) }}</span>{{ __('trust.tech_'.$n) }}</li>
                    @endforeach
                </ol>
            </details>
        </div>
    </section>
</x-layouts.public>
