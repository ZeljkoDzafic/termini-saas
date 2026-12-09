@php
    use App\Filament\Practice\Support\PracticeLang;
    $card = 'background:var(--dh-surface);border-radius:var(--dh-radius-lg);box-shadow:0 0 0 1px var(--dh-separator),var(--dh-shadow-card);padding:1.125rem 1.25rem';
    $currencyLabel = config('pricing.currencies.'.$currency.'.label', $currency);
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-5">
        @if ($state === null)
            <p class="text-sm" style="color:var(--dh-label-3)">{{ PracticeLang::t('practice.plans.no_tenant') }}</p>
        @else
            <div style="{{ $card }}" data-dh-tone="{{ $state->isDegraded() ? 'orange' : 'blue' }}">
                <p style="font-size:.8125rem;font-weight:500;color:var(--dh-label-2)">{{ PracticeLang::t('practice.plans.current') }}</p>
                <p style="font-family:var(--dh-font-display);font-size:1.875rem;font-weight:650;letter-spacing:-.02em;color:var(--dh-label)">{{ PracticeLang::t('practice.plans.names.'.$state->plan->code) }}</p>
                <p style="font-size:.8125rem;color:var(--dh-tone-text)">
                    {{ PracticeLang::t('practice.plans.status.'.$state->status) }}
                    @if ($state->isTrial() && $daysLeft !== null)
                        — {{ PracticeLang::choice('practice.plans.trial_days_left', $daysLeft) }}
                    @endif
                    @if ($state->periodEnd !== null && ! $state->isTrial())
                        — {{ PracticeLang::t('practice.plans.period_end', ['date' => $state->periodEnd->format('d.m.Y.')]) }}
                    @endif
                </p>
                @if ($state->isDegraded())
                    <p class="mt-2 text-sm" style="color:var(--dh-label)">{{ PracticeLang::t('practice.plans.degraded_notice') }}</p>
                @endif
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div style="{{ $card }}">
                    <h3 style="font-family:var(--dh-font-display);font-weight:600;font-size:1.0625rem;margin-bottom:.875rem;color:var(--dh-label)">{{ PracticeLang::t('practice.plans.usage') }}</h3>
                    @foreach ($rows as $row)
                        <div class="mb-3">
                            <div class="flex justify-between text-sm">
                                <span style="color:var(--dh-label)">{{ $row['label'] }}</span>
                                <span style="font-variant-numeric:tabular-nums;font-weight:600;color:var(--dh-label)">{{ $row['used'] }} / {{ $row['max'] ?? PracticeLang::t('practice.plans.unlimited') }}</span>
                            </div>
                            <div style="height:6px;border-radius:999px;background:var(--dh-fill);margin-top:.375rem;overflow:hidden">
                                <div style="height:100%;border-radius:999px;background:{{ $row['percent'] >= 100 ? 'var(--dh-danger, #d92d20)' : 'var(--dh-accent)' }};width:{{ $row['percent'] }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div style="{{ $card }}">
                    <h3 style="font-family:var(--dh-font-display);font-weight:600;font-size:1.0625rem;margin-bottom:.875rem;color:var(--dh-label)">{{ PracticeLang::t('practice.plans.included') }}</h3>
                    <ul class="flex flex-col gap-2 text-sm">
                        @foreach ($features as $feature)
                            <li style="color:{{ $feature['enabled'] ? 'var(--dh-label)' : 'var(--dh-label-3)' }}">{{ $feature['enabled'] ? '✓' : '—' }} {{ $feature['label'] }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div style="{{ $card }}">
                <h3 style="font-family:var(--dh-font-display);font-weight:600;font-size:1.0625rem;margin-bottom:.875rem;color:var(--dh-label)">{{ PracticeLang::t('practice.plans.compare') }}</h3>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ($plans as $plan)
                        <div style="border-radius:var(--dh-radius-sm);padding:.875rem;box-shadow:0 0 0 {{ $plan['code'] === $state->plan->code ? '2px var(--dh-accent)' : '1px var(--dh-separator)' }}">
                            <p style="font-weight:650;color:var(--dh-label)">{{ $plan['name'] }}</p>
                            <p class="text-sm" style="color:var(--dh-label-2)">{{ $plan['price'] !== null ? $plan['price'].' '.$currencyLabel.' '.PracticeLang::t('practice.plans.per_month') : PracticeLang::t('practice.plans.free_price') }}</p>
                            <ul class="mt-2 text-xs" style="color:var(--dh-label-2)">
                                @foreach ($plan['limits'] as $key => $value)
                                    <li>{{ PracticeLang::t('practice.plans.limits.'.$key) }}: {{ $value }}</li>
                                @endforeach
                                @foreach ($plan['features'] as $feature)
                                    <li>✓ {{ $feature }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
                <p class="mt-4 text-sm" style="color:var(--dh-label-2)">
                    {{ PracticeLang::t('practice.plans.change_hint') }}
                    @if (is_string($contactEmail) && $contactEmail !== '')
                        <a href="mailto:{{ $contactEmail }}" style="color:var(--dh-accent)">{{ $contactEmail }}</a>
                    @endif
                </p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
