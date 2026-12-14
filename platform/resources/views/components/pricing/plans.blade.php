{{-- Zajednicka komponenta cjenovnika (uzor dizajna). Podaci: PricingCatalog (config/pricing.php). Alpine: preklopnik valute. --}}
@php
    $check = '<svg class="mt-[3px] h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>';
    $multiCurrency = count($currencies) > 1 && $anyPrice;
@endphp
<div x-data="{ cur: @js($currency) }" data-pricing>
    @if ($multiCurrency)
        <div class="flex justify-center">
            <div class="inline-flex rounded-full bg-canvas-100 p-1 ring-1 ring-black/[.04]" role="radiogroup" aria-label="{{ __('ui.b2b_pricing_currency') }}">
                @foreach ($currencies as $code => $tag)
                    <button type="button" role="radio" x-on:click="cur = @js($code)" x-bind:aria-checked="cur === @js($code)" aria-checked="{{ $code === $currency ? 'true' : 'false' }}"
                            class="rounded-full px-4 py-1.5 text-sm font-semibold transition"
                            x-bind:class="cur === @js($code) ? 'bg-white text-brand-950 shadow-sm' : 'text-stone-500 hover:text-brand-950'"
                            @class(['bg-white text-brand-950 shadow-sm' => $code === $currency, 'text-stone-500' => $code !== $currency])>{{ $tag }}</button>
                @endforeach
            </div>
        </div>
    @endif

    <div class="{{ $multiCurrency ? 'mt-12' : '' }} grid gap-5 lg:grid-cols-3">
        @foreach ($plans as $plan)
            @php $key = $plan['key']; @endphp
            <div data-plan="{{ $key }}" @class([
                'relative flex flex-col rounded-[1.75rem] p-8',
                'bg-brand-950 text-white shadow-[0_30px_80px_-30px_rgba(29,29,74,.6)] lg:-my-3 lg:py-11' => $plan['featured'],
                'bg-canvas-100 text-brand-950' => ! $plan['featured'],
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
                    @foreach ($currencies as $code => $tag)
                        @php $amount = $plan['prices'][$code] ?? null; @endphp
                        <span x-show="cur === @js($code)" @if ($code !== $currency) x-cloak style="display:none" @endif class="whitespace-nowrap">
                            @if ($amount !== null)
                                <span class="font-display text-6xl font-extrabold tracking-[-0.03em] tabular-nums">{{ number_format($amount, 0, ',', '.') }}</span> <span class="text-2xl font-bold tracking-tight">{{ $label($code) }}</span>
                            @else
                                <span class="text-2xl font-bold tracking-tight" data-on-request>{{ __('pricing.on_request') }}</span>
                            @endif
                        </span>
                    @endforeach
                    <span @class(['ms-1 text-sm', 'text-white/70' => $plan['featured'], 'text-stone-500' => ! $plan['featured']])>{{ __('ui.b2b_plan_per_month') }}</span>
                </p>
                <ul @class(['mt-7 space-y-3 text-[15px]', 'text-white/90' => $plan['featured'], 'text-stone-700' => ! $plan['featured']])>
                    @php
                        $lines = [
                            $plan['staff'] ? __('ui.b2b_plan_staff', ['count' => $plan['staff']]) : __('ui.b2b_plan_staff_unlimited'),
                            $plan['locations'] === 1 ? __('ui.b2b_plan_one_location') : null,
                        ];
                        $tick = ['text-accent-300' => $plan['featured'], 'text-brand-600' => ! $plan['featured']];
                    @endphp
                    @foreach (array_filter($lines) as $line)
                        <li class="flex gap-3"><span @class($tick) aria-hidden="true">{!! $check !!}</span>{{ $line }}</li>
                    @endforeach
                    @if ($plan['locations'] === null)
                        @foreach ($currencies as $code => $tag)
                            @if (($plan['extra_location'][$code] ?? null) !== null)
                                <li class="flex gap-3" x-show="cur === @js($code)" @if ($code !== $currency) x-cloak style="display:none" @endif><span @class($tick) aria-hidden="true">{!! $check !!}</span>{{ __('ui.b2b_plan_more_locations', ['price' => $money($code, $plan['extra_location'][$code])]) }}</li>
                            @endif
                        @endforeach
                    @endif
                    @if ($plan['trial_days'])
                        <li class="flex gap-3"><span class="text-emerald-600" aria-hidden="true">{!! $check !!}</span>{{ __('ui.b2b_trial_note') }}</li>
                    @endif
                </ul>
                <div class="mt-auto pt-8">
                    @if ($plan['has_price'])
                        <a href="{{ route((string) config('pricing.cta_route')) }}" @class([
                            'block rounded-full px-6 py-4 text-center font-display text-base font-bold transition active:scale-[.98]',
                            'bg-white text-brand-950 hover:bg-brand-50' => $plan['featured'],
                            'bg-accent-600 text-white hover:bg-accent-700' => ! $plan['featured'],
                        ])>{{ __('ui.b2b_signup_cta') }}</a>
                    @endif
                    @if ($contactEmail)
                        <a href="mailto:{{ $contactEmail }}?subject={{ rawurlencode(__('ui.b2b_plan_'.$key)) }}" @class(['block text-center text-sm font-semibold', 'mt-3' => $plan['has_price'], 'rounded-full px-6 py-4 text-base ring-1 ring-black/10' => ! $plan['has_price'], 'text-white/80 hover:text-white' => $plan['featured'], 'text-brand-700 hover:text-brand-950' => ! $plan['featured']])>{{ __('ui.b2b_plan_cta') }}</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-14 rounded-[1.75rem] bg-canvas-100 p-8 sm:p-10">
        <h3 class="text-lg font-semibold text-brand-950">{{ __('ui.b2b_pricing_all_features') }}</h3>
        <ul class="mt-5 grid gap-x-8 gap-y-3 text-[15px] text-stone-700 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (range(1, 6) as $n)
                <li class="flex gap-3"><span class="text-brand-600" aria-hidden="true">{!! $check !!}</span>{{ __('ui.b2b_pricing_f'.$n) }}</li>
            @endforeach
        </ul>
    </div>
    <p class="mt-6 text-center text-sm text-stone-500">{{ __('ui.b2b_pricing_note') }} <span x-show="cur !== 'BAM'" @if ($currency === 'BAM') x-cloak style="display:none" @endif>{{ __('ui.b2b_pricing_currency_note') }}</span></p>
    <p class="mt-2 text-center text-sm text-stone-500">{{ __('pricing.tax_note') }}</p>
</div>
