@php
    // Skrivena marketinska stranica (/predstavljanje): link koji vlasnik salje stomatolozima.
    // Nije u meniju ni u sitemapi, i nosi noindex. Snimci su pravi ekrani sa demo podacima
    // (public/images/product/). Cijene iz config/pricing.php, kao na /za-ordinacije.
    $img = fn (string $name): string => asset('images/product/'.$name);
    $pricing = config('pricing');
    $code = $pricing['default_currency'][app()->getLocale()] ?? 'BAM';
    $c = $pricing['currencies'][$code];
    $money = fn (int $amount): string => $code === 'EUR'
        ? number_format($amount, 0, ',', '.').' €'
        : number_format($amount, 0, ',', '.').' '.$c['label'];
    $company = config('legal.company');
    $check = '<svg class="mt-1 h-5 w-5 shrink-0 text-accent-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>';
@endphp

<x-layouts.public :title="__('pitch.title')" :description="__('pitch.meta')" :noindex="true">
    <style>
        .dh-pitch-shot { border-radius: 1.25rem; box-shadow: 0 0 0 1px rgba(0,0,0,.06), 0 30px 70px -32px rgba(13,26,49,.45); background: #fff; }
        .dh-rise { animation: dh-rise .7s cubic-bezier(.2,.7,.2,1) both; }
        .dh-rise.d1 { animation-delay: .1s; } .dh-rise.d2 { animation-delay: .2s; }
        @keyframes dh-rise { from { opacity: 0; transform: translateY(16px); } }
        @media (prefers-reduced-motion: reduce) { .dh-rise { animation: none; } }
    </style>

    {{-- Hero --}}
    <section class="bg-brand-950 text-white">
        <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:px-8">
            <div>
                <p class="text-sm font-semibold text-accent-300">{{ __('pitch.eyebrow') }}</p>
                <h1 class="dh-rise mt-4 text-4xl font-semibold leading-[1.05] tracking-tight text-balance sm:text-6xl">{{ __('pitch.hero_title') }} <span class="text-accent-300">{{ __('pitch.hero_accent') }}</span></h1>
                <p class="dh-rise d1 mt-6 max-w-xl text-lg leading-relaxed text-white/75">{{ __('pitch.hero_body') }}</p>
                <div class="dh-rise d2 mt-9 flex flex-wrap gap-3">
                    <a href="{{ route('signup.practice') }}" class="inline-flex min-h-12 items-center rounded-full bg-white px-7 text-base font-semibold text-brand-950 transition hover:bg-accent-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-300 focus-visible:ring-offset-2 focus-visible:ring-offset-brand-950">{{ __('pitch.cta_signup') }}</a>
                    <a href="#cijene" class="inline-flex min-h-12 items-center rounded-full px-6 text-base font-semibold text-white/85 ring-1 ring-white/25 transition hover:text-white hover:ring-white/50">{{ __('pitch.cta_pricing') }}</a>
                </div>
            </div>
            <img src="{{ $img('calendar-week.jpg') }}" alt="{{ __('pitch.cal_title') }}" class="dh-pitch-shot dh-rise d1 w-full" width="1600" height="1000">
        </div>
    </section>

    {{-- Problem --}}
    <section class="bg-white">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
            <h2 class="max-w-3xl text-3xl font-semibold tracking-tight text-brand-950 text-balance sm:text-4xl">{{ __('pitch.problem_title') }}</h2>
            <div class="mt-10 grid gap-5 md:grid-cols-3">
                @foreach (['p1', 'p2', 'p3'] as $k)
                    <div class="rounded-3xl bg-canvas-100 p-7">
                        <h3 class="text-lg font-semibold text-brand-950">{{ __('pitch.'.$k.'_t') }}</h3>
                        <p class="mt-2 leading-relaxed text-stone-600">{{ __('pitch.'.$k.'_b') }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Kalendar --}}
    <section class="bg-canvas-100">
        <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-2 lg:px-8">
            <img src="{{ $img('calendar-day.jpg') }}" alt="{{ __('pitch.cal_title') }}" class="dh-pitch-shot w-full" loading="lazy" width="1600" height="1000">
            <div>
                <p class="text-sm font-semibold text-accent-600">{{ __('pitch.cal_eyebrow') }}</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight text-brand-950 text-balance sm:text-4xl">{{ __('pitch.cal_title') }}</h2>
                <ul class="mt-8 space-y-4 text-[17px] leading-relaxed text-stone-700">
                    @foreach (['cal_1', 'cal_2', 'cal_3', 'cal_4'] as $k)
                        <li class="flex gap-3">{!! $check !!}<span>{{ __('pitch.'.$k) }}</span></li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    {{-- Podsjetnici --}}
    <section class="bg-brand-950 text-white">
        <div class="mx-auto grid max-w-7xl gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] lg:px-8">
            <div>
                <p class="text-sm font-semibold text-accent-300">{{ __('pitch.rem_eyebrow') }}</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{{ __('pitch.rem_title') }}</h2>
                <ul class="mt-8 space-y-4 text-[17px] leading-relaxed text-white/80">
                    @foreach (['rem_1', 'rem_2', 'rem_3', 'rem_4'] as $k)
                        <li class="flex gap-3"><svg class="mt-1 h-5 w-5 shrink-0 text-accent-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg><span>{{ __('pitch.'.$k) }}</span></li>
                    @endforeach
                </ul>
            </div>
            <div class="flex flex-col justify-center gap-4">
                <div class="rounded-3xl bg-white/[.06] p-7 ring-1 ring-white/10">
                    <p class="text-xl font-semibold">Telegram</p>
                    <span class="mt-3 inline-flex rounded-full bg-emerald-400/15 px-3 py-1 text-sm font-semibold text-emerald-200">{{ __('pitch.rem_ready') }}</span>
                </div>
                <div class="rounded-3xl bg-white/[.06] p-7 ring-1 ring-white/10">
                    <p class="text-xl font-semibold">Viber · WhatsApp · SMS</p>
                    <span class="mt-3 inline-flex rounded-full bg-accent-300/15 px-3 py-1 text-sm font-semibold text-accent-200">{{ __('pitch.rem_soon') }}</span>
                    <p class="mt-3 text-white/70">{{ __('pitch.rem_soon_body') }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- Cekaonica + karton --}}
    <section class="bg-white">
        <div class="mx-auto max-w-7xl space-y-20 px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
            <div class="grid items-center gap-12 lg:grid-cols-2">
                <div>
                    <p class="text-sm font-semibold text-accent-600">{{ __('pitch.wait_eyebrow') }}</p>
                    <h2 class="mt-3 text-3xl font-semibold tracking-tight text-brand-950 text-balance sm:text-4xl">{{ __('pitch.wait_title') }}</h2>
                    <p class="mt-5 text-[17px] leading-relaxed text-stone-600">{{ __('pitch.wait_body') }}</p>
                </div>
                <img src="{{ $img('waiting-room.jpg') }}" alt="{{ __('pitch.wait_title') }}" class="dh-pitch-shot w-full" loading="lazy" width="1600" height="1000">
            </div>
            <div class="grid items-center gap-12 lg:grid-cols-2">
                <img src="{{ $img('odontogram.jpg') }}" alt="{{ __('pitch.chart_title') }}" class="dh-pitch-shot w-full lg:order-first" loading="lazy" width="1600" height="823">
                <div class="lg:order-last">
                    <p class="text-sm font-semibold text-accent-600">{{ __('pitch.chart_eyebrow') }}</p>
                    <h2 class="mt-3 text-3xl font-semibold tracking-tight text-brand-950 text-balance sm:text-4xl">{{ __('pitch.chart_title') }}</h2>
                    <p class="mt-5 text-[17px] leading-relaxed text-stone-600">{{ __('pitch.chart_body') }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- Dijeljenje kartona uz saglasnost pacijenta --}}
    <section class="bg-brand-950 text-white">
        <div class="mx-auto grid max-w-7xl items-center gap-10 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:px-8">
            <div>
                <p class="text-sm font-semibold text-accent-300">{{ __('pitch.share_eyebrow') }}</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{{ __('pitch.share_title') }}</h2>
                <p class="mt-5 text-[17px] leading-relaxed text-white/75">{{ __('pitch.share_body') }}</p>
            </div>
            <div class="rounded-3xl bg-white/[.06] p-8 ring-1 ring-white/10">
                <svg class="h-10 w-10 text-accent-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m9 12 2 2 4-4"/></svg>
                <p class="mt-4 text-lg font-semibold leading-snug">{{ __('pitch.share_note') }}</p>
            </div>
        </div>
    </section>

    {{-- Imenik i marketing kanal --}}
    <section class="bg-white">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
            <p class="text-sm font-semibold text-accent-600">{{ __('pitch.dir_eyebrow') }}</p>
            <h2 class="mt-3 max-w-3xl text-3xl font-semibold tracking-tight text-brand-950 text-balance sm:text-4xl">{{ __('pitch.dir_title') }}</h2>
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['dir_1', 'dir_2', 'dir_3', 'dir_4'] as $k)
                    <div class="rounded-3xl bg-canvas-100 p-7"><p class="text-[16px] leading-relaxed text-stone-700">{{ __('pitch.'.$k) }}</p></div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Naplata + profil --}}
    <section class="bg-canvas-100">
        <div class="mx-auto grid max-w-7xl gap-6 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-2 lg:px-8">
            @foreach ([['bill', ['bill_1', 'bill_2', 'bill_3', 'bill_4']], ['prof', ['prof_1', 'prof_2', 'prof_3', 'prof_4']]] as [$key, $items])
                <div class="flex flex-col rounded-3xl bg-white p-8 shadow-sm ring-1 ring-black/[.04] sm:p-10">
                    <p class="text-sm font-semibold text-accent-600">{{ __('pitch.'.$key.'_eyebrow') }}</p>
                    <h2 class="mt-3 text-2xl font-semibold tracking-tight text-brand-950 text-balance sm:text-3xl">{{ __('pitch.'.$key.'_title') }}</h2>
                    <ul class="mt-6 space-y-3 text-[16px] leading-relaxed text-stone-700">
                        @foreach ($items as $k)
                            <li class="flex gap-3">{!! $check !!}<span>{{ __('pitch.'.$k) }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Aplikacije --}}
    <section class="bg-white">
        <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
            <div>
                <p class="text-sm font-semibold text-accent-600">{{ __('pitch.apps_eyebrow') }}</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight text-brand-950 text-balance sm:text-4xl">{{ __('pitch.apps_title') }}</h2>
                <div class="mt-8 grid gap-5 md:grid-cols-2">
                    <div class="rounded-3xl bg-canvas-100 p-7"><h3 class="text-lg font-semibold text-brand-950">Moj Zubar</h3><p class="mt-2 leading-relaxed text-stone-600">{{ __('pitch.apps_patient_body') }}</p></div>
                    <div class="rounded-3xl bg-canvas-100 p-7"><h3 class="text-lg font-semibold text-brand-950">Moj Zubar Pro</h3><p class="mt-2 leading-relaxed text-stone-600">{{ __('pitch.apps_pro_body') }}</p></div>
                </div>
                <p class="mt-6 text-sm text-stone-500">{{ __('pitch.apps_note') }}</p>
            </div>
        </div>
    </section>

    {{-- Sigurnost --}}
    <section class="bg-canvas-100">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
            <p class="text-sm font-semibold text-accent-600">{{ __('pitch.sec_eyebrow') }}</p>
            <h2 class="mt-3 max-w-3xl text-3xl font-semibold tracking-tight text-brand-950 text-balance sm:text-4xl">{{ __('pitch.sec_title') }}</h2>
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['sec_1', 'sec_2', 'sec_3', 'sec_4'] as $k)
                    <div class="rounded-3xl bg-white p-7 shadow-sm ring-1 ring-black/[.04]">
                        <h3 class="font-semibold text-brand-950">{{ __('pitch.'.$k.'_t') }}</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-stone-600">{{ __('pitch.'.$k.'_b') }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Cijene --}}
    <section id="cijene" class="bg-white">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
            <p class="text-sm font-semibold text-accent-600">{{ __('pitch.price_eyebrow') }}</p>
            <h2 class="mt-3 max-w-3xl text-3xl font-semibold tracking-tight text-brand-950 text-balance sm:text-4xl">{{ __('pitch.price_title') }}</h2>
            <div class="mt-10 grid gap-5 md:grid-cols-3">
                @foreach ($pricing['plans'] as $key => $plan)
                    <div @class(['flex flex-col rounded-3xl p-8', 'bg-brand-950 text-white' => $plan['featured'], 'bg-canvas-100 text-brand-950' => ! $plan['featured']])>
                        <h3 class="text-2xl font-semibold tracking-tight">{{ __('ui.b2b_plan_'.$key) }}</h3>
                        <p @class(['mt-1 text-sm', 'text-white/70' => $plan['featured'], 'text-stone-600' => ! $plan['featured']])>{{ __('ui.b2b_plan_'.$key.'_for') }}</p>
                        <p class="mt-6 whitespace-nowrap"><span class="text-5xl font-semibold tracking-tight">{{ $money((int) $c[$key]) }}</span> <span @class(['text-sm', 'text-white/70' => $plan['featured'], 'text-stone-600' => ! $plan['featured']])>{{ __('ui.b2b_plan_per_month') }}</span></p>
                        <p @class(['mt-5 text-[15px]', 'text-white/80' => $plan['featured'], 'text-stone-700' => ! $plan['featured']])>
                            {{ $plan['doctors'] ? __('ui.b2b_plan_doctors', ['count' => $plan['doctors']]) : __('ui.b2b_plan_doctors_unlimited') }}
                            · {{ $plan['locations'] === 1 ? __('ui.b2b_plan_one_location') : __('ui.b2b_plan_more_locations', ['price' => $money((int) $c['extra_location'])]) }}
                        </p>
                    </div>
                @endforeach
            </div>
            <p class="mt-6 text-sm text-stone-600">{{ __('pitch.price_note') }} <a href="{{ route('public.for-practices') }}#cijene" class="font-semibold text-brand-700 underline-offset-4 hover:underline">{{ __('pitch.price_more') }} →</a></p>
        </div>
    </section>

    {{-- Kraj --}}
    <section class="bg-brand-950 text-white">
        <div class="mx-auto max-w-4xl px-4 py-20 text-center sm:px-6 sm:py-28 lg:px-8">
            <h2 class="text-3xl font-semibold tracking-tight text-balance sm:text-5xl">{{ __('pitch.final_title') }}</h2>
            <p class="mx-auto mt-5 max-w-2xl text-lg leading-relaxed text-white/75">{{ __('pitch.final_body') }}</p>
            <a href="{{ route('signup.practice') }}" class="mt-9 inline-flex min-h-12 items-center rounded-full bg-white px-8 text-base font-semibold text-brand-950 transition hover:bg-accent-100">{{ __('pitch.cta_signup') }}</a>
            <p class="mt-12 text-sm text-white/60">{{ __('pitch.contact') }}: {{ $company['legal_name'] ?? '' }} · {{ $company['email'] ?? '' }} · {{ $company['phone'] ?? '' }}</p>
        </div>
    </section>
</x-layouts.public>
