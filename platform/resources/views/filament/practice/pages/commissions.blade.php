<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-3">
        <label for="commission-period" class="text-sm text-gray-600 dark:text-gray-300">{{ __('commissions.period') }}</label>
        <select id="commission-period" wire:model.live="period" class="rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-white/5">
            <option value="this_month">{{ __('commissions.this_month') }}</option>
            <option value="last_month">{{ __('commissions.last_month') }}</option>
            <option value="this_year">{{ __('commissions.this_year') }}</option>
        </select>
    </div>

    <x-filament::section>
        <x-slot name="heading">{{ __('commissions.summary') }}</x-slot>
        <p class="mb-3 text-xs text-gray-500">{{ __('commissions.basis_note') }}</p>
        @if ($report['summary'] === [])
            <p class="text-sm text-gray-500">{{ __('commissions.none') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-gray-500">
                        <th class="py-2 pr-4">{{ __('commissions.provider') }}</th>
                        <th class="py-2 pr-4 text-right">{{ __('commissions.appointments') }}</th>
                        <th class="py-2 pr-4 text-right">{{ __('commissions.base') }}</th>
                        <th class="py-2 text-right">{{ __('commissions.commission') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($report['summary'] as $row)
                        <tr class="border-t border-gray-100 dark:border-white/10">
                            <td class="py-2 pr-4 font-medium text-gray-950 dark:text-white">{{ $row['provider'] }}</td>
                            <td class="py-2 pr-4 text-right tabular-nums">{{ $row['appointments'] }}</td>
                            <td class="py-2 pr-4 text-right tabular-nums">{{ number_format((float) $row['base'], 2, ',', '.') }} {{ $row['currency'] }}</td>
                            <td class="py-2 text-right font-semibold tabular-nums">{{ number_format((float) $row['commission'], 2, ',', '.') }} {{ $row['currency'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
