<x-filament-panels::page>
    <style>
        @media print {
            .fi-sidebar, .fi-topbar, .fi-header, .dh-no-print, .fi-sidebar-close-overlay { display: none !important; }
            .fi-main-ctn, .fi-main, .fi-page { padding: 0 !important; margin: 0 !important; max-width: none !important; }
            body { background: #fff !important; }
            .dh-print-sheet { box-shadow: none !important; border: 0 !important; padding: 0 !important; }
            .dh-print-sheet tr { break-inside: avoid; }
        }
    </style>

    <div class="dh-no-print flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-500">{{ __('practice.print_schedule.hint') }}</p>
        <x-filament::button icon="heroicon-o-printer" x-on:click="window.print()">{{ __('practice.print_schedule.print') }}</x-filament::button>
    </div>

    <div class="dh-print-sheet rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 text-gray-950">
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-gray-200 pb-3">
            <h2 class="text-xl font-bold">{{ $locationName }} · {{ $dayLabel }}</h2>
            <span class="text-xs text-gray-500">{{ __('practice.print_schedule.printed_at', ['time' => $printedAt]) }}</span>
        </div>

        @if ($rows === [])
            <p class="py-8 text-center text-gray-500">{{ __('practice.print_schedule.empty') }}</p>
        @else
            <table class="mt-3 w-full text-sm" data-print-schedule>
                <thead>
                    <tr class="text-start text-xs uppercase tracking-wide text-gray-500">
                        <th class="py-2 pe-3 text-start font-semibold">{{ __('practice.print_schedule.col_time') }}</th>
                        <th class="py-2 pe-3 text-start font-semibold">{{ __('practice.print_schedule.col_patient') }}</th>
                        <th class="py-2 pe-3 text-start font-semibold">{{ __('practice.print_schedule.col_contact') }}</th>
                        <th class="py-2 pe-3 text-start font-semibold">{{ __('practice.print_schedule.col_service') }}</th>
                        <th class="py-2 pe-3 text-start font-semibold">{{ __('practice.print_schedule.col_dentist') }}</th>
                        <th class="py-2 text-start font-semibold">{{ __('practice.print_schedule.col_note') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($rows as $row)
                        <tr>
                            <td class="py-2.5 pe-3 font-semibold tabular-nums whitespace-nowrap">{{ $row['time'] }}</td>
                            <td class="py-2.5 pe-3 font-medium">{{ $row['patient'] }}<span class="block text-xs font-normal text-gray-500">{{ $row['status'] }}</span></td>
                            <td class="py-2.5 pe-3 tabular-nums">{{ $row['contact'] }}</td>
                            <td class="py-2.5 pe-3">{{ $row['service'] }}</td>
                            <td class="py-2.5 pe-3">{{ $row['provider'] }}</td>
                            <td class="py-2.5 w-40 border-b border-dotted border-gray-300"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <p class="mt-4 text-[11px] text-gray-400">{{ __('practice.print_schedule.footer') }}</p>
    </div>
</x-filament-panels::page>
