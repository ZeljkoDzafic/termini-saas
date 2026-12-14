<x-filament-panels::page>
    <p class="text-sm font-semibold {{ $enabled ? 'text-success-600' : 'text-warning-600' }}" data-fiscal-platform-switch>
        {{ $enabled ? __('platform.fiscal_platforma_on') : __('platform.fiscal_platforma_off') }}
    </p>

    <x-filament::section>
        @forelse ($rows as $row)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 py-3 last:border-0 dark:border-white/5" data-fiscal-row>
                <p class="font-semibold text-gray-950 dark:text-white">{{ $row['organization'] }}</p>
                <p class="text-sm text-gray-500">
                    {{ __('platform.fiscal_mod') }}: {{ __('practice.fiscal.mode_'.$row['mode']) }}
                    · {{ __('platform.fiscal_uredjaj') }}: {{ $row['ready'] === null ? '—' : ($row['ready'] ? __('practice.fiscal.device_ready') : \App\Filament\Practice\Support\FiscalInvoiceState::reasonLabel($row['problem'])) }}
                    · {{ __('platform.fiscal_cekanje') }}: {{ $row['pending'] }}
                    · {{ __('platform.fiscal_nepoznato') }}: {{ $row['needs_reconcile'] }}
                    · {{ __('platform.fiscal_neuspjelo') }}: {{ $row['failed'] }}
                    @if ($row['checked_at']) · {{ __('platform.fiscal_provjera') }}: {{ \Illuminate\Support\Carbon::parse($row['checked_at'])->format('d.m.Y H:i') }} @endif
                </p>
            </div>
        @empty
            <p class="text-sm text-gray-500">{{ __('platform.fiscal_prazno') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
