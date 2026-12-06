@php
    // Stranica za ordinacije (spec 002 PX-10). Svi snimci ekrana su PRAVI ekrani programa sa
    // sintetickim demo podacima (DemoSeeder/DemoScheduleSeeder), u public/images/product/.
    // Cijene i proba dolaze iz config/pricing.php (odluka vlasnika proizvoda 2026-12-05).
    $img = fn (string $name): string => asset('images/product/'.$name);
    $features = [
        ['calendar', 'calendar-week.jpg', 'blue'],
        ['waiting', 'waiting-room.jpg', 'orange'],
        ['billing', 'invoices.jpg', 'green'],
        ['reports', 'reports.jpg', 'violet'],
    ];
    $pricing = config('pricing');
    $currencies = $pricing['currencies'];
    $currency = $pricing['default_currency'][app()->getLocale()] ?? 'BAM';
    $money = fn (string $code, int $amount): string => $code === 'EUR'
        ? number_format($amount, 0, ',', '.').' €'
        : number_format($amount, 0, ',', '.').' '.$currencies[$code]['label'];
    $trust = ['b2b_security_1', 'b2b_security_2', 'b2b_security_3', 'b2b_check_2', 'b2b_check_3', 'b2b_check_1'];
@endphp

<x-layouts.public :title="__('ui.b2b_title')" :description="__('ui.b2b_hero_body')">
    <style>
        .dh-marquee { display: flex; gap: 2.5rem; width: max-content; animation: dh-marquee 38s linear infinite; }
        @keyframes dh-marquee { to { transform: translateX(-50%); } }
        @media (prefers-reduced-motion: reduce) { .dh-marquee { animation: none; } }
        .dh-float { animation: dh-float 6s ease-in-out infinite; }
        .dh-float.d2 { animation-delay: -2s; } .dh-float.d3 { animation-delay: -4s; }
        @keyframes dh-float { 50% { transform: translateY(-8px); } }
        @media (prefers-reduced-motion: reduce) { .dh-float { animation: none; } }
        .dh-shot { box-shadow: 0 0 0 1px rgba(0,0,0,.06), 0 30px 80px -30px rgba(13,26,49,.45); }
    </style>

    {{-- ─── Hero ─────────────────────────────────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden bg-white">
        <div aria-hidden="true" class="pointer-events-none absolute -top-48 left-1/2 h-[42rem] w-[64rem] -translate-x-1/2 rounded-full bg-gradient-to-b from-brand-100/80 via-brand-50/50 to-transparent blur-3xl"></div>
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-40" style="background-image: radial-gradient(rgba(22,41,74,.09) 1px, transparent 1px); background-size: 24px 24px; mask-image: linear-gradient(to bottom, black, transparent 70%);"></div>

        <div class="relative mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 pt-20 sm:pt-28 text-center">
            <p class="inline-flex items-center gap-2 rounded-full bg-white/80 px-3.5 py-1.5 text-sm font-semibold text-brand-700 ring-1 ring-brand-900/10 backdrop-blur">
                <span class="h-1.5 w-1.5 rounded-full bg-accent-500"></span>{{ __('ui.b2b_eyebrow') }}
            </p>
            <h1 class="mt-6 text-[2.9rem] leading-[1.02] sm:text-7xl lg:text-[5.5rem] font-bold tracking-[-0.045em] text-brand-950 text-balance">
                {{ __('ui.b2b_hero_title') }}
                <span class="block bg-gradient-to-r from-brand-700 via-brand-500 to-cyan-500 bg-clip-text text-transparent">{{ __('ui.b2b_hero_accent') }}</span>
            </h1>
            <p class="mx-auto mt-7 max-w-2xl text-lg sm:text-xl leading-relaxed text-stone-500 text-pretty">{{ __('ui.b2b_hero_body') }}</p>
            <div class="mt-10 flex flex-wrap items-center justify-center gap-3">
                <a href="{{ route('signup.practice') }}" class="rounded-2xl bg-brand-950 px-7 py-4 text-base font-semibold text-white shadow-[0_12px_30px_-12px_rgba(13,26,49,.6)] transition hover:bg-brand-800 active:scale-[.98]">{{ __('ui.b2b_signup_cta') }}</a>
                <a href="#funkcije" class="rounded-2xl bg-white px-7 py-4 text-base font-semibold text-brand-950 ring-1 ring-black/[.08] transition hover:bg-stone-50">{{ __('ui.b2b_cta_secondary') }} ↓</a>
                <a href="#cijene" class="rounded-2xl px-7 py-4 text-base font-semibold text-brand-700 transition hover:text-brand-950">{{ __('ui.b2b_nav_pricing') }} →</a>
            </div>
            <ul class="mt-7 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-stone-500">
                @foreach (['b2b_check_1', 'b2b_check_2', 'b2b_check_3'] as $check)
                    <li class="flex items-center gap-1.5"><svg class="h-4 w-4 text-emerald-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>{{ __('ui.'.$check) }}</li>
                @endforeach
            </ul>
        </div>

        {{-- Proizvod: pravi ekran u okviru browsera + telefon + kartice stvarnih dogadjaja --}}
        <div class="relative mx-auto mt-16 max-w-6xl px-4 sm:px-6 lg:px-8 pb-24">
            <div class="relative">
                <div class="dh-shot overflow-hidden rounded-2xl bg-white">
                    <div class="flex items-center gap-2 border-b border-black/[.06] bg-stone-50 px-4 py-2.5">
                        <span class="h-3 w-3 rounded-full bg-[#ff5f57]"></span><span class="h-3 w-3 rounded-full bg-[#febc2e]"></span><span class="h-3 w-3 rounded-full bg-[#28c840]"></span>
                        <span class="mx-auto rounded-md bg-white px-4 py-1 text-xs text-stone-400 ring-1 ring-black/[.06]">{{ parse_url(url('/'), PHP_URL_HOST) }}/practice</span>
                    </div>
                    <img src="{{ $img('calendar-day.jpg') }}" alt="{{ __('ui.b2b_feature_calendar_title') }}" class="block w-full" width="1800" height="1085" fetchpriority="high">
                </div>

                <div class="absolute -right-2 -bottom-10 hidden w-56 sm:block lg:-right-10 lg:w-64">
                    <div class="dh-shot overflow-hidden rounded-[2.4rem] border-[10px] border-brand-950 bg-brand-950">
                        <img src="{{ $img('mobile-emergency.jpg') }}" alt="{{ __('ui.b2b_mobile_title') }}" class="block w-full rounded-[1.7rem]" loading="lazy" width="780" height="1688">
                    </div>
                </div>

                <div class="dh-float absolute -left-4 top-16 hidden rounded-2xl bg-white/90 px-4 py-3 text-left shadow-[0_20px_50px_-20px_rgba(13,26,49,.45)] ring-1 ring-black/[.05] backdrop-blur md:block lg:-left-12">
                    <p class="flex items-center gap-2 text-sm font-semibold text-brand-950"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-100 text-emerald-600">✓</span>{{ __('ui.b2b_float_confirmed') }}</p>
                    <p class="mt-1 pl-9 text-xs text-stone-500">{{ __('ui.b2b_float_confirmed_sub') }}</p>
                </div>
                <div class="dh-float d2 absolute -left-6 bottom-24 hidden rounded-2xl bg-white/90 px-4 py-3 text-left shadow-[0_20px_50px_-20px_rgba(13,26,49,.45)] ring-1 ring-black/[.05] backdrop-blur lg:block lg:-left-16">
                    <p class="text-xs font-semibold text-stone-400">{{ __('ui.b2b_float_waiting') }}</p>
                    <p class="mt-1 flex gap-4 text-sm"><span><b class="text-lg text-blue-600">2</b> <span class="text-stone-500">·</span></span><span><b class="text-lg text-amber-500">2</b> <span class="text-stone-500">·</span></span><span><b class="text-lg text-emerald-500">1</b></span></p>
                </div>
                <div class="dh-float d3 absolute right-24 -top-6 hidden rounded-2xl bg-white/90 px-4 py-3 text-left shadow-[0_20px_50px_-20px_rgba(13,26,49,.45)] ring-1 ring-black/[.05] backdrop-blur lg:block">
                    <p class="text-xs font-semibold text-stone-400">{{ __('ui.b2b_float_paid') }}</p>
                    <p class="text-lg font-bold tabular-nums text-brand-950">50,00 KM</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ─── Traka povjerenja ─────────────────────────────────────────────────────────────── --}}
    <section class="overflow-hidden border-y border-black/[.05] bg-[#f5f5f7] py-5" aria-label="{{ __('ui.b2b_security_eyebrow') }}">
        <div class="dh-marquee">
            @foreach ([...$trust, ...$trust] as $item)
                <span class="flex shrink-0 items-center gap-2.5 text-sm font-medium text-stone-600" @if ($loop->index >= count($trust)) aria-hidden="true" @endif>
                    <svg class="h-4 w-4 text-brand-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 5 6v6c0 4.4 3 7.6 7 9 4-1.4 7-4.6 7-9V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg>
                    {{ __('ui.'.$item) }}
                </span>
            @endforeach
        </div>
    </section>

    {{-- ─── Mreza: ono sto nema niko drugi ───────────────────────────────────────────────── --}}
    <section class="bg-white">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-24 sm:py-32">
            <div class="mx-auto max-w-3xl text-center">
                <p class="text-sm font-semibold tracking-wide text-accent-600">{{ __('ui.b2b_network_eyebrow') }}</p>
                <h2 class="mt-3 text-4xl sm:text-6xl font-bold tracking-[-0.04em] text-brand-950 text-balance">{{ __('ui.b2b_network_title') }}</h2>
            </div>
            <div class="mt-16 grid gap-5 md:grid-cols-3">
                @foreach ([[1, 'from-blue-500 to-indigo-600', 'M21 21l-4.3-4.3M11 18a7 7 0 1 1 0-14 7 7 0 0 1 0 14Z'], [2, 'from-rose-500 to-red-600', 'M12 8v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z'], [3, 'from-emerald-500 to-teal-600', 'M8 12h8M8 8h8m-8 8h5M6 3h12a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z']] as [$n, $gradient, $path])
                    <div class="rounded-3xl bg-[#f5f5f7] p-8">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br {{ $gradient }} text-white shadow-lg">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                        </span>
                        <h3 class="mt-6 text-xl font-semibold tracking-tight text-brand-950">{{ __('ui.b2b_network_'.$n.'_title') }}</h3>
                        <p class="mt-2 text-base leading-relaxed text-stone-500">{{ __('ui.b2b_network_'.$n.'_body') }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ─── Funkcije: pravi ekrani, naizmjenicno ─────────────────────────────────────────── --}}
    <section id="funkcije" class="bg-[#f5f5f7]">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-24 sm:py-32">
            <p class="text-center text-sm font-semibold tracking-wide text-accent-600">{{ __('ui.b2b_features_eyebrow') }}</p>
            <div class="mt-16 space-y-28">
                @foreach ($features as [$key, $shot, $tone])
                    <div class="grid items-center gap-12 lg:grid-cols-12">
                        <div @class(['lg:col-span-4', 'lg:order-2' => $loop->odd])>
                            <h3 class="text-3xl sm:text-4xl font-bold tracking-[-0.03em] text-brand-950 text-balance">{{ __('ui.b2b_feature_'.$key.'_title') }}</h3>
                            <p class="mt-4 text-lg leading-relaxed text-stone-500">{{ __('ui.b2b_feature_'.$key.'_body') }}</p>
                        </div>
                        <div @class(['lg:col-span-8', 'lg:order-1' => $loop->odd])>
                            <img src="{{ $img($shot) }}" alt="{{ __('ui.b2b_feature_'.$key.'_title') }}" class="dh-shot w-full rounded-2xl" loading="lazy" width="1800" height="1085">
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ─── Odontogram ───────────────────────────────────────────────────────────────────── --}}
    <section class="bg-white">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 pt-24 sm:pt-32">
            <div class="mx-auto max-w-3xl text-center">
                <h2 class="text-4xl sm:text-5xl font-bold tracking-[-0.04em] text-brand-950 text-balance">{{ __('ui.b2b_teeth_title') }}</h2>
                <p class="mt-5 text-lg leading-relaxed text-stone-500">{{ __('ui.b2b_teeth_body') }}</p>
            </div>
            <div class="dh-shot mt-12 overflow-x-auto rounded-3xl bg-[#f8fafc] p-6">
                <x-odontogram.teeth class="min-w-[720px]" :teeth="\App\Domain\Clinical\Odontogram\OdontogramVisual::demo()" />
            </div>
        </div>
    </section>

    {{-- ─── Podsjetnici ──────────────────────────────────────────────────────────────────── --}}
    <section class="bg-white">
        <div class="mx-auto grid max-w-6xl items-center gap-14 px-4 sm:px-6 lg:px-8 py-24 sm:py-32 lg:grid-cols-2">
            <div>
                <h2 class="text-4xl sm:text-5xl font-bold tracking-[-0.04em] text-brand-950">{{ __('ui.b2b_reminders_title') }}</h2>
                <p class="mt-5 text-lg leading-relaxed text-stone-500">{{ __('ui.b2b_reminders_body') }}</p>
                <div class="mt-8 flex flex-wrap gap-2">
                    @foreach (['Telegram' => 'bg-sky-50 text-sky-700', 'Viber' => 'bg-violet-50 text-violet-700', 'WhatsApp' => 'bg-emerald-50 text-emerald-700', 'SMS' => 'bg-stone-100 text-stone-700'] as $channel => $style)
                        <span class="rounded-full px-4 py-1.5 text-sm font-semibold {{ $style }}">{{ $channel }}</span>
                    @endforeach
                </div>
            </div>
            <div aria-hidden="true" class="mx-auto w-full max-w-sm rounded-[2rem] bg-[#f5f5f7] p-6">
                <div class="space-y-3">
                    <div class="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-md bg-violet-500 px-4 py-2.5 text-sm text-white">{{ trans('notifications.appointment_reminder_with_practice', ['time' => now()->addDay()->format('d.m.Y.').' u 09:30', 'practice' => 'Osmijeh']) }}</div>
                    <div class="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-md bg-violet-500 px-4 py-2.5 text-sm text-white">{{ trans('notifications.appointment_respond', ['url' => parse_url(url('/'), PHP_URL_HOST).'/termin/…']) }}</div>
                    <div class="w-fit rounded-2xl rounded-bl-md bg-white px-4 py-2.5 text-sm font-semibold text-emerald-600 ring-1 ring-black/[.05]">✓ {{ __('ui.respond_confirm') }}</div>
                </div>
            </div>
        </div>
    </section>

    {{-- ─── Sigurnost ────────────────────────────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden bg-brand-950">
        <div aria-hidden="true" class="pointer-events-none absolute -left-32 -top-32 h-[30rem] w-[30rem] rounded-full bg-brand-600/30 blur-3xl"></div>
        <div class="relative mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-24 sm:py-32">
            <p class="text-sm font-semibold tracking-wide text-accent-300">{{ __('ui.b2b_security_eyebrow') }}</p>
            <h2 class="mt-3 max-w-3xl text-4xl sm:text-5xl font-bold tracking-[-0.04em] text-white text-balance">{{ __('ui.b2b_security_title') }}</h2>
            <div class="mt-14 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([1, 2, 3, 4] as $n)
                    <div class="rounded-3xl bg-white/[.06] p-7 ring-1 ring-white/10">
                        <span class="text-3xl font-bold tabular-nums text-accent-300">0{{ $n }}</span>
                        <p class="mt-4 text-base leading-relaxed text-white/85">{{ __('ui.b2b_security_'.$n) }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ─── Mobilna aplikacija ───────────────────────────────────────────────────────────── --}}
    <section class="bg-white">
        <div class="mx-auto grid max-w-6xl items-center gap-14 px-4 sm:px-6 lg:px-8 py-24 sm:py-32 lg:grid-cols-2">
            <div class="flex justify-center gap-5" aria-hidden="true">
                @foreach (['mobile-emergency.jpg', 'mobile-portal.jpg'] as $phone)
                    <div @class(['dh-shot w-44 overflow-hidden rounded-[2.2rem] border-[9px] border-brand-950 bg-brand-950 sm:w-52', 'mt-12' => $loop->last])>
                        <img src="{{ $img($phone) }}" alt="" class="block w-full rounded-[1.6rem]" loading="lazy" width="780" height="1688">
                    </div>
                @endforeach
            </div>
            <div>
                <h2 class="text-4xl sm:text-5xl font-bold tracking-[-0.04em] text-brand-950">{{ __('ui.b2b_mobile_title') }}</h2>
                <p class="mt-5 text-lg leading-relaxed text-stone-500">{{ __('ui.b2b_mobile_body') }}</p>
            </div>
        </div>
    </section>

    {{-- ─── Cijene ───────────────────────────────────────────────────────────────────────── --}}
    <section id="cijene" class="bg-white scroll-mt-20" x-data="{ cur: @js($currency) }">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-24 sm:py-32">
            <div class="mx-auto max-w-3xl text-center">
                <p class="text-sm font-semibold tracking-wide text-accent-600">{{ __('ui.b2b_pricing_eyebrow') }}</p>
                <h2 class="mt-3 text-4xl sm:text-6xl font-bold tracking-[-0.04em] text-brand-950 text-balance">{{ __('ui.b2b_pricing_title') }}</h2>
                <p class="mx-auto mt-5 max-w-xl text-lg text-stone-500">{{ __('ui.b2b_pricing_body') }}</p>
            </div>

            <div class="mt-10 flex justify-center">
                <div class="inline-flex rounded-full bg-[#f5f5f7] p-1 ring-1 ring-black/[.04]" role="radiogroup" aria-label="{{ __('ui.b2b_pricing_currency') }}">
                    @foreach ($currencies as $code => $c)
                        <button type="button" role="radio" x-on:click="cur = @js($code)" x-bind:aria-checked="cur === @js($code)" aria-checked="{{ $code === $currency ? 'true' : 'false' }}"
                                class="rounded-full px-4 py-1.5 text-sm font-semibold transition"
                                x-bind:class="cur === @js($code) ? 'bg-white text-brand-950 shadow-sm' : 'text-stone-500 hover:text-brand-950'"
                                @class(['bg-white text-brand-950 shadow-sm' => $code === $currency, 'text-stone-500' => $code !== $currency])>{{ $code === 'BAM' ? 'KM' : $code }}</button>
                    @endforeach
                </div>
            </div>

            <div class="mt-12 grid gap-5 lg:grid-cols-3">
                @foreach ($pricing['plans'] as $key => $plan)
                    <div data-plan="{{ $key }}" @class([
                        'relative flex flex-col rounded-3xl p-8',
                        'bg-brand-950 text-white shadow-[0_30px_80px_-30px_rgba(13,26,49,.6)] lg:-my-3 lg:py-11' => $plan['featured'],
                        'bg-[#f5f5f7] text-brand-950' => ! $plan['featured'],
                    ])>
                        @if ($plan['featured'])
                            <span class="absolute -top-3 left-8 rounded-full bg-accent-600 px-3 py-1 text-xs font-semibold tracking-wide text-white shadow-sm">{{ __('ui.b2b_plan_popular') }}</span>
                        @elseif ($plan['trial_days'])
                            <span class="absolute -top-3 left-8 rounded-full bg-emerald-700 px-3 py-1 text-xs font-semibold tracking-wide text-white shadow-sm">{{ __('ui.b2b_trial_badge') }}</span>
                        @endif
                        <h3 class="text-2xl font-bold tracking-tight">{{ __('ui.b2b_plan_'.$key) }}</h3>
                        {{-- Opis zauzima uvijek dva reda, pa cijene i liste u sve tri kartice stoje na istoj liniji. --}}
                        <p @class(['mt-1 text-sm leading-5 lg:min-h-10', 'text-white/70' => $plan['featured'], 'text-stone-500' => ! $plan['featured']])>{{ __('ui.b2b_plan_'.$key.'_for') }}</p>
                        <p class="mt-7 flex flex-wrap items-baseline gap-x-2" data-price>
                            @foreach ($currencies as $code => $c)
                                <span x-show="cur === @js($code)" @if ($code !== $currency) x-cloak style="display:none" @endif class="whitespace-nowrap"><span class="text-5xl font-bold tracking-[-0.04em] tabular-nums">{{ number_format($c[$key], 0, ',', '.') }}</span> <span class="text-2xl font-bold tracking-tight">{{ $c['label'] }}</span></span>
                            @endforeach
                            <span @class(['ms-1 text-sm', 'text-white/70' => $plan['featured'], 'text-stone-500' => ! $plan['featured']])>{{ __('ui.b2b_plan_per_month') }}</span>
                        </p>
                        <ul @class(['mt-7 space-y-3 text-[15px]', 'text-white/90' => $plan['featured'], 'text-stone-700' => ! $plan['featured']])>
                            @php
                                $lines = [
                                    $plan['doctors'] ? __('ui.b2b_plan_doctors', ['count' => $plan['doctors']]) : __('ui.b2b_plan_doctors_unlimited'),
                                    $plan['locations'] === 1 ? __('ui.b2b_plan_one_location') : null,
                                ];
                            @endphp
                            @foreach (array_filter($lines) as $line)
                                <li class="flex gap-3"><span @class(['text-accent-300' => $plan['featured'], 'text-brand-600' => ! $plan['featured']]) aria-hidden="true"><svg class="mt-[3px] h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg></span>{{ $line }}</li>
                            @endforeach
                            @if ($plan['locations'] === null)
                                @foreach ($currencies as $code => $c)
                                    <li class="flex gap-3" x-show="cur === @js($code)" @if ($code !== $currency) x-cloak style="display:none" @endif><span @class(['text-accent-300' => $plan['featured'], 'text-brand-600' => ! $plan['featured']]) aria-hidden="true"><svg class="mt-[3px] h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg></span>{{ __('ui.b2b_plan_more_locations', ['price' => $money($code, $c['extra_location'])]) }}</li>
                                @endforeach
                            @endif
                            @if ($plan['trial_days'])
                                <li class="flex gap-3"><span class="text-emerald-600" aria-hidden="true"><svg class="mt-[3px] h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg></span>{{ __('ui.b2b_trial_note') }}</li>
                            @endif
                        </ul>
                        <div class="mt-auto pt-8">
                            <a href="{{ route('signup.practice') }}" @class([
                                'block rounded-2xl px-6 py-3.5 text-center text-base font-semibold transition active:scale-[.98]',
                                'bg-white text-brand-950 hover:bg-stone-100' => $plan['featured'],
                                'bg-brand-950 text-white hover:bg-brand-800' => ! $plan['featured'],
                            ])>{{ __('ui.b2b_signup_cta') }}</a>
                            @if ($pricing['contact_email'])
                                <a href="mailto:{{ $pricing['contact_email'] }}?subject={{ rawurlencode(__('ui.b2b_plan_'.$key)) }}" @class(['mt-3 block text-center text-sm font-semibold', 'text-white/80 hover:text-white' => $plan['featured'], 'text-brand-700 hover:text-brand-950' => ! $plan['featured']])>{{ __('ui.b2b_plan_cta') }}</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-14 rounded-3xl bg-[#f5f5f7] p-8 sm:p-10">
                <h3 class="text-lg font-semibold text-brand-950">{{ __('ui.b2b_pricing_all_features') }}</h3>
                <ul class="mt-5 grid gap-x-8 gap-y-3 text-[15px] text-stone-700 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (range(1, 6) as $n)
                        <li class="flex gap-3"><span class="text-brand-600" aria-hidden="true"><svg class="mt-[3px] h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg></span>{{ __('ui.b2b_pricing_f'.$n) }}</li>
                    @endforeach
                </ul>
            </div>
            <p class="mt-6 text-center text-sm text-stone-500">{{ __('ui.b2b_pricing_note') }} <span x-show="cur !== 'BAM'" @if ($currency === 'BAM') x-cloak style="display:none" @endif>{{ __('ui.b2b_pricing_currency_note') }}</span></p>
        </div>
    </section>

    {{-- ─── FAQ ──────────────────────────────────────────────────────────────────────────── --}}
    <section class="bg-[#f5f5f7]">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-24 sm:py-28">
            <h2 class="text-center text-4xl font-bold tracking-[-0.04em] text-brand-950">{{ __('ui.b2b_faq_title') }}</h2>
            <div class="mt-12 space-y-3">
                @foreach ([1, 2, 3, 4] as $n)
                    <details class="group rounded-2xl bg-white px-6 py-5 ring-1 ring-black/[.04] open:shadow-sm">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-lg font-semibold text-brand-950">
                            {{ __('ui.b2b_faq_'.$n.'_q') }}
                            <span aria-hidden="true" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-stone-100 text-stone-500 transition duration-300 group-open:rotate-45"><svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>
                        </summary>
                        <p class="mt-3 text-base leading-relaxed text-stone-500">{{ __('ui.b2b_faq_'.$n.'_a') }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ─── Zavrsni poziv ────────────────────────────────────────────────────────────────── --}}
    <section class="bg-white">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 py-24 text-center">
            <h2 class="text-4xl sm:text-6xl font-bold tracking-[-0.045em] text-brand-950 text-balance">{{ __('ui.b2b_final_title') }}</h2>
            <p class="mx-auto mt-5 max-w-xl text-lg text-stone-500">{{ __('ui.b2b_final_body') }}</p>
            <div class="mt-10 flex flex-wrap justify-center gap-3">
                <a href="{{ route('signup.practice') }}" class="inline-flex rounded-2xl bg-brand-950 px-8 py-4 text-base font-semibold text-white shadow-[0_12px_30px_-12px_rgba(13,26,49,.6)] transition hover:bg-brand-800 active:scale-[.98]">{{ __('ui.b2b_signup_cta') }}</a>
                <a href="{{ url('/practice/login') }}" class="inline-flex rounded-2xl bg-white px-8 py-4 text-base font-semibold text-brand-950 ring-1 ring-black/10 transition hover:bg-stone-50">{{ __('ui.b2b_cta_primary') }}</a>
            </div>
        </div>
    </section>
</x-layouts.public>
