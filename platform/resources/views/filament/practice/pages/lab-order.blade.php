<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="dh-card lg:col-span-2" style="padding: 1.75rem;">
            <div class="flex items-center gap-3">
                <span class="dh-pill" data-dh-tone="{{ match ($order->status) { 'ready' => 'green', 'sent' => 'orange', 'cancelled', 'delivered' => 'gray', default => 'blue' } }}">{{ __('practice.lab.status.'.$order->status) }}</span>
                <span class="font-mono text-sm text-gray-500">{{ $order->code() }}</span>
            </div>
            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">{{ __('practice.ui.pacijent') }}</dt><dd class="font-semibold text-gray-950 dark:text-white">{{ $patient }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.lab.fields.work_type') }}</dt><dd class="font-semibold text-gray-950 dark:text-white">{{ __('practice.lab.types.'.$order->work_type) }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.lab.fields.teeth') }}</dt><dd class="text-gray-950 dark:text-white">{{ $order->teeth ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.lab.fields.shade') }}</dt><dd class="text-gray-950 dark:text-white">{{ $order->shade ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.lab.fields.due_date') }}</dt><dd class="text-gray-950 dark:text-white">{{ $order->due_date?->format('d.m.Y.') ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.lab.fields.lab_price') }}</dt><dd class="font-semibold tabular-nums text-gray-950 dark:text-white">{{ $order->lab_price !== null ? number_format((float) $order->lab_price, 2, ',', '.').' '.($order->currency === 'BAM' ? 'KM' : $order->currency) : '—' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-gray-500">{{ __('practice.lab.fields.lab_name') }}</dt><dd class="text-gray-950 dark:text-white">{{ $order->lab_name }}@if ($order->lab_contact) · {{ $order->lab_contact }}@endif</dd></div>
            </dl>
            @if ($order->instructions)<div class="mt-5 whitespace-pre-line rounded-xl bg-gray-50 p-4 text-sm text-gray-800 dark:bg-white/5 dark:text-gray-200">{{ $order->instructions }}</div>@endif
            @if ($order->lab_note)<p class="mt-4 text-sm text-gray-600 dark:text-gray-300"><b>{{ __('practice.lab.lab_note') }}:</b> {{ $order->lab_note }}</p>@endif
        </div>
        @if ($link)
            <aside class="dh-card" style="padding: 1.5rem;">
                <h3 class="font-semibold text-gray-950 dark:text-white">{{ __('practice.lab.link') }}</h3>
                <p class="mt-1 text-sm text-gray-500">{{ __('practice.lab.link_hint') }}</p>
                @if ($qr)<div class="mx-auto mt-4 w-44 [&_svg]:h-auto [&_svg]:w-full">{!! $qr !!}</div>@endif
                <div class="mt-4 flex gap-2" x-data="{ copied: false }">
                    <x-filament::button color="gray" size="sm" icon="heroicon-o-clipboard" x-on:click="navigator.clipboard.writeText(@js($link)); copied = true">
                        <span x-show="! copied">{{ __('practice.lab.copy') }}</span><span x-show="copied">✓</span>
                    </x-filament::button>
                    <x-filament::button tag="a" :href="$link" target="_blank" size="sm" color="gray" icon="heroicon-o-arrow-top-right-on-square">{{ __('practice.intake.qr_open') }}</x-filament::button>
                </div>
            </aside>
        @endif
    </div>
</x-filament-panels::page>
