@php
    use App\Filament\Practice\Support\BillingPresenter;
    use App\Filament\Practice\Support\PracticeLang;
    use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentInfolist;
    $card = 'background:var(--dh-surface);border-radius:var(--dh-radius-lg);box-shadow:0 0 0 1px var(--dh-separator),var(--dh-shadow-card);padding:1.125rem 1.25rem';
    $max = static fn (array $rows): float => max(1.0, ...array_map(static fn (array $r): float => (float) $r['amount'], $rows ?: [['amount' => '1']]));
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-5">
        <div style="display:inline-flex;width:fit-content;gap:2px;padding:3px;border-radius:var(--dh-radius-sm);background:var(--dh-fill)">
            @foreach (['this_month', 'last_month', 'this_year'] as $option)
                <button type="button" wire:click="$set('period', '{{ $option }}')"
                        style="padding:.3125rem .875rem;border-radius:7px;font-size:.8125rem;font-weight:{{ $period === $option ? 600 : 500 }};{{ $period === $option ? 'background:var(--dh-surface);box-shadow:0 1px 3px rgb(0 0 0 / .1);color:var(--dh-label)' : 'color:var(--dh-label-2)' }}">
                    {{ PracticeLang::t('practice.reports.'.$option) }}
                </button>
            @endforeach
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['revenue', BillingPresenter::money($report['revenue']), PracticeLang::t('practice.reports.revenue_hint'), 'green'],
                ['unpaid', BillingPresenter::money($report['unpaid']), PracticeLang::t('practice.reports.unpaid_hint'), 'orange'],
                ['completed', (string) $report['completed'], PracticeLang::t('practice.reports.cancelled', ['count' => $report['cancelled']]), 'blue'],
                ['no_shows', (string) $report['no_shows'], PracticeLang::t('practice.reports.no_show_loss', ['amount' => BillingPresenter::money($report['no_show_loss'])]), 'red'],
            ] as [$key, $value, $hint, $tone])
                <div style="{{ $card }}" data-dh-tone="{{ $tone }}">
                    <p style="font-size:.8125rem;font-weight:500;color:var(--dh-label-2)">{{ PracticeLang::t('practice.reports.'.$key) }}</p>
                    <p style="font-family:var(--dh-font-display);font-size:1.875rem;font-weight:650;letter-spacing:-.02em;font-variant-numeric:tabular-nums;color:var(--dh-label)">{{ $value }}</p>
                    <p style="font-size:.8125rem;color:var(--dh-tone-text)">{{ $hint }}</p>
                </div>
            @endforeach
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            @foreach (['by_provider', 'by_service'] as $section)
                @php $rows = $report[$section]; $top = $max($rows); @endphp
                <div style="{{ $card }}">
                    <h3 style="font-family:var(--dh-font-display);font-weight:600;font-size:1.0625rem;margin-bottom:.875rem;color:var(--dh-label)">{{ PracticeLang::t('practice.reports.'.$section) }}</h3>
                    @forelse ($rows as $row)
                        <div class="mb-3">
                            <div class="flex justify-between text-sm"><span style="color:var(--dh-label)">{{ $row['label'] }}</span><span style="font-variant-numeric:tabular-nums;font-weight:600;color:var(--dh-label)">{{ BillingPresenter::money($row['amount']) }}</span></div>
                            <div style="height:6px;border-radius:999px;background:var(--dh-fill);margin-top:.375rem;overflow:hidden"><div style="height:100%;border-radius:999px;background:var(--dh-accent);width:{{ round((float) $row['amount'] / $top * 100) }}%"></div></div>
                        </div>
                    @empty
                        <p class="text-sm" style="color:var(--dh-label-3)">{{ PracticeLang::t('practice.reports.no_data') }}</p>
                    @endforelse
                </div>
            @endforeach
        </div>

        @foreach (['service', 'provider', 'location'] as $dimension)
            <div style="{{ $card }}" data-breakdown="{{ $dimension }}">
                <h3 style="font-family:var(--dh-font-display);font-weight:600;font-size:1.0625rem;margin-bottom:.875rem;color:var(--dh-label)">{{ PracticeLang::t('reports_detail.title_'.$dimension) }}</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm" style="color:var(--dh-label)">
                        <thead>
                            <tr style="color:var(--dh-label-2);text-align:left">
                                <th class="py-1 pr-3 font-medium">{{ PracticeLang::t('reports_detail.col_name') }}</th>
                                <th class="py-1 pr-3 font-medium">{{ PracticeLang::t('reports_detail.col_total') }}</th>
                                <th class="py-1 pr-3 font-medium">{{ PracticeLang::t('reports_detail.col_completed') }}</th>
                                <th class="py-1 pr-3 font-medium">{{ PracticeLang::t('reports_detail.col_cancelled') }}</th>
                                <th class="py-1 pr-3 font-medium">{{ PracticeLang::t('reports_detail.col_no_show') }}</th>
                                <th class="py-1 font-medium">{{ PracticeLang::t('reports_detail.col_rate') }}</th>
                            </tr>
                        </thead>
                        <tbody style="font-variant-numeric:tabular-nums">
                            @forelse ($breakdown[$dimension] as $row)
                                <tr>
                                    <td class="py-1 pr-3">{{ $row['label'] }}</td>
                                    <td class="py-1 pr-3">{{ $row['total'] }}</td>
                                    <td class="py-1 pr-3">{{ $row['completed'] }}</td>
                                    <td class="py-1 pr-3">{{ $row['cancelled'] }}</td>
                                    <td class="py-1 pr-3">{{ $row['no_show'] }}</td>
                                    <td class="py-1">{{ $row['no_show_rate'] }}%</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-2" style="color:var(--dh-label-3)">{{ PracticeLang::t('practice.reports.no_data') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        <div class="grid gap-4 lg:grid-cols-2">
            <div style="{{ $card }}">
                <p style="font-size:.8125rem;font-weight:500;color:var(--dh-label-2)">{{ PracticeLang::t('practice.reports.new_patients') }}</p>
                <p style="font-family:var(--dh-font-display);font-size:1.875rem;font-weight:650;color:var(--dh-label)">{{ $report['new_patients'] }}</p>
            </div>
            <div style="{{ $card }}">
                <h3 style="font-family:var(--dh-font-display);font-weight:600;font-size:1.0625rem;margin-bottom:.75rem;color:var(--dh-label)">{{ PracticeLang::t('practice.reports.by_source') }}</h3>
                <div class="flex flex-wrap gap-2">
                    @forelse ($report['by_source'] as $source)
                        <span class="rounded-full px-3 py-1 text-sm" style="background:var(--dh-fill);color:var(--dh-label)">{{ AppointmentInfolist::sourceLabel($source['label']) }} · <b>{{ $source['count'] }}</b></span>
                    @empty
                        <p class="text-sm" style="color:var(--dh-label-3)">{{ PracticeLang::t('practice.reports.no_data') }}</p>
                    @endforelse
                </div>
            </div>
        </div>

    </div>
</x-filament-panels::page>
