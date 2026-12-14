<x-filament-panels::page>
    <p class="max-w-3xl text-sm text-gray-500">{{ __('practice.fiscal.intro') }}</p>

    @unless ($platformEnabled)
        <x-filament::section>
            <p class="text-sm font-semibold text-warning-600" data-fiscal-platform-off>{{ __('practice.fiscal.platform_off') }}</p>
        </x-filament::section>
    @endunless

    <x-filament::section :heading="__('practice.fiscal.settings')">
        @if ($setting)
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">{{ __('practice.fiscal.mode') }}</dt><dd class="font-semibold" data-fiscal-mode>{{ __('practice.fiscal.mode_'.$setting->mode->value) }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.fiscal.transport') }}</dt><dd class="font-semibold">{{ __('practice.fiscal.transport_'.$setting->transport->value) }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.fiscal.base_url') }}</dt><dd class="font-mono">{{ $setting->base_url ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.fiscal.api_key') }}</dt><dd data-fiscal-key>{{ $setting->hasApiKey() ? '••••••••  ('.__('practice.fiscal.api_key_set').')' : __('practice.fiscal.api_key_unset') }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.fiscal.serial') }}</dt><dd class="font-mono">{{ $setting->device_serial ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.fiscal.default_tax_label') }}</dt><dd class="font-mono">{{ $setting->default_tax_label ?? '—' }}</dd></div>
                @if ($setting->training_mode)
                    <div class="sm:col-span-2"><dd class="font-semibold text-warning-600" data-fiscal-training>{{ __('practice.fiscal.training_banner') }}</dd></div>
                @endif
            </dl>
        @else
            <p class="text-sm text-gray-500">{{ __('practice.fiscal.not_configured') }}</p>
        @endif
        <p class="mt-3 text-xs text-gray-500">{{ __('practice.fiscal.pin_note') }}</p>
    </x-filament::section>

    <x-filament::section :heading="__('practice.fiscal.device')">
        @if ($state)
            <p class="text-sm font-semibold {{ ($state['ready'] ?? false) ? 'text-success-600' : 'text-danger-600' }}" data-fiscal-device>
                {{ ($state['ready'] ?? false) ? __('practice.fiscal.device_ready') : \App\Filament\Practice\Support\FiscalInvoiceState::reasonLabel($state['problem'] ?? null) }}
            </p>
            <p class="text-xs text-gray-500">{{ __('practice.fiscal.last_checked', ['time' => \Carbon\CarbonImmutable::parse($state['checked_at'])->setTimezone(\App\Filament\Practice\Support\PracticeOptions::timezone())->format('d.m.Y H:i')]) }}</p>
            @if (! empty($state['tax_labels']))
                <p class="mt-2 text-sm">{{ __('practice.fiscal.tax_labels') }}: <span class="font-mono">{{ implode(', ', array_keys($state['tax_labels'])) }}</span></p>
            @endif
        @else
            <p class="text-sm text-gray-500">{{ __('practice.fiscal.never_checked') }}</p>
        @endif
    </x-filament::section>

    <x-filament::section :heading="__('practice.fiscal.queue')">
        <dl class="grid gap-3 text-sm sm:grid-cols-3" data-fiscal-queue>
            <div><dt class="text-gray-500">{{ __('practice.fiscal.q_pending') }}</dt><dd class="text-xl font-bold">{{ $summary['pending'] }}</dd></div>
            <div><dt class="text-gray-500">{{ __('practice.fiscal.q_needs_reconcile') }}</dt><dd class="text-xl font-bold">{{ $summary['needs_reconcile'] }}</dd></div>
            <div><dt class="text-gray-500">{{ __('practice.fiscal.q_failed') }}</dt><dd class="text-xl font-bold text-danger-600">{{ $summary['failed'] }}</dd></div>
        </dl>
        @foreach ($recent as $entry)
            <p class="mt-2 border-t border-gray-100 pt-2 text-xs text-gray-500 dark:border-white/5">
                {{ $entry->created_at->setTimezone(\App\Filament\Practice\Support\PracticeOptions::timezone())->format('d.m.Y H:i') }}
                · {{ __('practice.fiscal.kind_'.$entry->kind->value) }} · {{ __('practice.fiscal.status_'.$entry->status) }}
                @if ($entry->last_error_class) · {{ \App\Filament\Practice\Support\FiscalInvoiceState::reasonLabel($entry->last_error_class) }} @endif
            </p>
        @endforeach
    </x-filament::section>
</x-filament-panels::page>
