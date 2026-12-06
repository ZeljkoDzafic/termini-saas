@php
    use App\Filament\Practice\Support\BillingPresenter;
    use App\Filament\Practice\Support\PracticeLang;
    use App\Filament\Practice\Support\PracticeOptions;
    $tz = PracticeOptions::timezone();
@endphp

<x-filament-widgets::widget>
    <style>
        .dh-po { display: flex; flex-direction: column; gap: 1rem; }
        .dh-po-alert { display: flex; gap: .625rem; align-items: flex-start; padding: .75rem 1rem; border-radius: var(--dh-radius-md); background: color-mix(in srgb, var(--dh-red) var(--dh-tone-mix), var(--dh-surface)); color: color-mix(in srgb, var(--dh-red) 78%, var(--dh-label)); font-weight: 600; font-size: .875rem; }
        .dh-po-cards { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); }
        .dh-po-card { background: var(--dh-surface); border-radius: var(--dh-radius-lg); padding: 1rem 1.125rem; box-shadow: 0 0 0 1px var(--dh-separator), var(--dh-shadow-card); display: flex; flex-direction: column; gap: .25rem; min-height: 6.5rem; }
        .dh-po-label { font-size: .75rem; font-weight: 600; color: var(--dh-label-2); }
        .dh-po-value { font-family: var(--dh-font-display); font-size: 1.25rem; font-weight: 650; letter-spacing: -.015em; color: var(--dh-label); font-variant-numeric: tabular-nums; }
        .dh-po-sub { font-size: .8125rem; color: var(--dh-label-3); }
        .dh-po-value.is-debt { color: var(--dh-red); }
        .dh-po-value.is-muted { color: var(--dh-label-3); font-weight: 500; font-size: 1rem; }
        .dh-po-bar { height: 6px; border-radius: 999px; background: var(--dh-fill); overflow: hidden; margin-top: .375rem; }
        .dh-po-bar span { display: block; height: 100%; border-radius: 999px; background: var(--dh-green); }
        .dh-po-head { display: flex; justify-content: space-between; align-items: center; }
        .dh-po-tl { background: var(--dh-surface); border-radius: var(--dh-radius-lg); box-shadow: 0 0 0 1px var(--dh-separator), var(--dh-shadow-card); padding: 1rem 1.125rem; }
        .dh-po-tl h3 { font-family: var(--dh-font-display); font-size: 1.0625rem; font-weight: 600; margin-bottom: .75rem; color: var(--dh-label); }
        .dh-po-ev { position: relative; display: grid; grid-template-columns: 6.5rem 1fr; gap: .75rem; padding: .5rem 0 .5rem 1.125rem; }
        .dh-po-ev::before { content: ""; position: absolute; left: .25rem; top: 0; bottom: 0; width: 1px; background: var(--dh-separator); }
        .dh-po-ev i { position: absolute; left: 0; top: .875rem; width: .5625rem; height: .5625rem; border-radius: 999px; background: var(--dh-tone); box-shadow: 0 0 0 3px var(--dh-surface); }
        .dh-po-ev time { font-size: .75rem; color: var(--dh-label-3); font-variant-numeric: tabular-nums; padding-top: .125rem; }
        .dh-po-ev strong { display: block; font-weight: 600; font-size: .875rem; color: var(--dh-label); }
        .dh-po-ev span { font-size: .8125rem; color: var(--dh-label-2); }
    </style>

    @if ($overview !== null)
        <div class="dh-po">
            @if ($alerts !== [])
                <div class="dh-po-alert" role="alert">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-5 w-5 shrink-0" />
                    <span>{{ collect($alerts)->map(fn ($a) => is_array($a) ? ($a['text'] ?? '') : '')->filter()->implode(' · ') }}</span>
                </div>
            @endif

            <div class="dh-po-cards">
                <div class="dh-po-card">
                    <div class="dh-po-head">
                        <span class="dh-po-label">{{ PracticeLang::t('practice.patient_overview.next_visit') }}</span>
                        @if ($bookUrl)
                            <a href="{{ $bookUrl }}" class="text-xs font-semibold" style="color: var(--dh-accent)">{{ PracticeLang::t('practice.patient_overview.book') }}</a>
                        @endif
                    </div>
                    @if ($overview['next'])
                        <span class="dh-po-value">{{ $when($overview['next']) }}</span>
                        <span class="dh-po-sub">{{ $overview['next']->service->name ?? '' }} · {{ $overview['next']->provider->display_name ?? '' }}</span>
                    @else
                        <span class="dh-po-value is-muted">{{ PracticeLang::t('practice.patient_overview.none_booked') }}</span>
                    @endif
                </div>

                <div class="dh-po-card">
                    <span class="dh-po-label">{{ PracticeLang::t('practice.patient_overview.last_visit') }}</span>
                    @if ($overview['last'])
                        <span class="dh-po-value">{{ $overview['last']->slot->start?->setTimezone($tz)->format('d.m.Y') }}</span>
                        <span class="dh-po-sub">{{ $overview['last']->service->name ?? '' }}</span>
                    @else
                        <span class="dh-po-value is-muted">{{ PracticeLang::t('practice.patient_overview.never') }}</span>
                    @endif
                </div>

                @if ($withBilling)
                    <div class="dh-po-card">
                        <span class="dh-po-label">{{ PracticeLang::t('practice.patient_overview.balance') }}</span>
                        @if (bccomp($overview['balance'] ?? '0', '0', 2) > 0)
                            <span class="dh-po-value is-debt">{{ BillingPresenter::money($overview['balance']) }}</span>
                            <span class="dh-po-sub">{{ PracticeLang::choice('practice.patient_overview.unpaid_invoices', $overview['unpaid_invoices']) }}</span>
                        @else
                            <span class="dh-po-value is-muted">{{ PracticeLang::t('practice.patient_overview.no_debt') }}</span>
                        @endif
                    </div>
                @endif

                @if ($withClinical)
                    <div class="dh-po-card">
                        <span class="dh-po-label">{{ PracticeLang::t('practice.patient_overview.treatment_plan') }}</span>
                        @if ($overview['plan'])
                            <span class="dh-po-value" style="font-size: 1rem">{{ $overview['plan']['title'] }}</span>
                            <span class="dh-po-sub">{{ PracticeLang::t('practice.patient_overview.plan_progress', ['done' => $overview['plan']['done'], 'total' => $overview['plan']['total']]) }}</span>
                            <div class="dh-po-bar"><span style="width: {{ $overview['plan']['total'] > 0 ? round($overview['plan']['done'] / $overview['plan']['total'] * 100) : 0 }}%"></span></div>
                        @else
                            <span class="dh-po-value is-muted">{{ PracticeLang::t('practice.patient_overview.no_plan') }}</span>
                        @endif
                    </div>
                @endif
            </div>

            <div class="dh-po-tl">
                <h3>{{ PracticeLang::t('practice.patient_overview.timeline') }}</h3>
                @forelse ($overview['timeline'] as $event)
                    <div class="dh-po-ev" data-dh-tone="{{ $event['tone'] }}">
                        <i aria-hidden="true"></i>
                        <time>{{ $event['at']->setTimezone($tz)->format('d.m.Y H:i') }}</time>
                        <div>
                            <strong>
                                @if ($event['type'] === 'payment')
                                    {{ PracticeLang::t('practice.patient_overview.event_payment') }} · {{ BillingPresenter::money($event['title']) }}
                                @elseif ($event['type'] === 'procedure')
                                    {{ PracticeLang::t('practice.patient_overview.event_procedure') }} · {{ $event['title'] }}
                                @else
                                    {{ $event['title'] }}
                                @endif
                            </strong>
                            <span>
                                @if (str_starts_with($event['type'], 'appointment.'))
                                    {{ PracticeLang::t('practice.status.'.substr($event['type'], 12)) }}@if ($event['detail'] !== '') · {{ $event['detail'] }}@endif
                                @elseif ($event['type'] === 'payment')
                                    {{ PracticeLang::t('practice.billing.methods.'.$event['detail']) }}
                                @else
                                    {{ $event['detail'] }}
                                @endif
                            </span>
                        </div>
                    </div>
                @empty
                    <p class="dh-po-sub">{{ PracticeLang::t('practice.patient_overview.timeline_empty') }}</p>
                @endforelse
            </div>
        </div>
    @endif
</x-filament-widgets::widget>
