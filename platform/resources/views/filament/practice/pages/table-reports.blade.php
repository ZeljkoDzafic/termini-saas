<x-filament-panels::page>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center gap-3">
            @if (count($locations) > 1)
                <select wire:model.live="location" class="rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
                    @foreach ($locations as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            @endif
            <label class="flex items-center gap-2 text-sm">{{ __('tables.report.from') }} <input type="date" wire:model.live="from" class="rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5"></label>
            <label class="flex items-center gap-2 text-sm">{{ __('tables.report.to') }} <input type="date" wire:model.live="to" class="rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5"></label>
        </div>

        @if ($report)
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['reservations', 'covers', 'walk_ins', 'cancelled', 'no_shows'] as $key)
                    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
                        <div class="text-xs text-gray-600">{{ __('tables.report.'.$key) }}</div>
                        <div class="text-2xl font-semibold tabular-nums">{{ $report['totals'][$key] }}</div>
                    </div>
                @endforeach
                <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
                    <div class="text-xs text-gray-600">{{ __('tables.report.no_show_rate') }}</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ $report['totals']['no_show_rate'] }}%</div>
                </div>
                <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
                    <div class="text-xs text-gray-600">{{ __('tables.report.occupancy') }}</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ $report['totals']['occupancy'] }}%</div>
                </div>
            </div>
            <p class="text-xs text-gray-600">{{ __('tables.report.definitions') }}</p>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ __('tables.report.date') }}</th><th class="p-2">{{ __('tables.report.reservations') }}</th><th class="p-2">{{ __('tables.report.covers') }}</th><th class="p-2">{{ __('tables.report.walk_ins') }}</th><th class="p-2">{{ __('tables.report.cancelled') }}</th><th class="p-2">{{ __('tables.report.no_shows') }}</th><th class="p-2">{{ __('tables.report.occupancy') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($report['days'] as $day)
                        <tr class="border-t border-gray-950/5" wire:key="rd-{{ $day['date'] }}">
                            <td class="p-2 tabular-nums">{{ $day['date'] }}</td><td class="p-2">{{ $day['reservations'] }}</td><td class="p-2">{{ $day['covers'] }}</td><td class="p-2">{{ $day['walk_ins'] }}</td><td class="p-2">{{ $day['cancelled'] }}</td><td class="p-2">{{ $day['no_shows'] }}</td><td class="p-2">{{ $day['occupancy'] }}%</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
