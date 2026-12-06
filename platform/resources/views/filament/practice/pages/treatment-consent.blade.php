<x-filament-panels::page>
    <style>
        @media print {
            .fi-sidebar, .fi-topbar, .fi-header, .dh-no-print { display: none !important; }
            .fi-main { padding: 0 !important; }
            .dh-print-doc { box-shadow: none !important; }
        }
    </style>
    <div class="grid gap-6 lg:grid-cols-3">
        <article class="dh-card dh-print-doc lg:col-span-2" style="padding: 2rem;">
            <p class="text-sm text-gray-500">{{ $patient }}@if ($doctor) · {{ $doctor }}@endif · {{ $consent->created_at?->format('d.m.Y.') }}</p>
            <h2 class="mt-2 text-xl font-bold text-gray-950 dark:text-white">{{ $consent->title }}</h2>
            <div class="mt-4 whitespace-pre-line text-[15px] leading-relaxed text-gray-800 dark:text-gray-200">{{ $consent->body }}</div>
            @if ($signature)
                <div class="mt-8 grid gap-4 border-t border-gray-950/10 pt-6 sm:grid-cols-2 dark:border-white/10">
                    <div>
                        <p class="text-xs text-gray-500">{{ __('practice.consent.signed_by') }}</p>
                        <img src="{{ $signature }}" alt="{{ __('practice.consent.signed_by') }}" class="mt-1 h-24 w-auto">
                        <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $signer }}</p>
                        <p class="text-xs text-gray-500">{{ $consent->signed_at?->setTimezone(\App\Filament\Practice\Support\PracticeOptions::timezone())->format('d.m.Y. H:i') }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">{{ __('practice.consent.hash') }}</p>
                        <p class="mt-1 break-all font-mono text-xs text-gray-700 dark:text-gray-300">{{ $consent->document_hash }}</p>
                    </div>
                </div>
            @endif
        </article>

        <aside class="dh-no-print space-y-4">
            <div class="dh-card" style="padding: 1.5rem;">
                <span class="dh-pill" data-dh-tone="{{ $consent->status === 'signed' ? 'green' : 'orange' }}">{{ __('practice.consent.status_'.$consent->status) }}</span>
                @if ($link)
                    <h3 class="mt-4 font-semibold text-gray-950 dark:text-white">{{ __('practice.consent.sign_now') }}</h3>
                    <p class="mt-1 text-sm text-gray-500">{{ __('practice.consent.sign_hint') }}</p>
                    @if ($qr)<div class="mx-auto mt-4 w-48 [&_svg]:h-auto [&_svg]:w-full">{!! $qr !!}</div>@endif
                    <x-filament::button tag="a" :href="$link" target="_blank" class="mt-4 w-full" icon="heroicon-o-device-tablet">{{ __('practice.consent.sign_now') }}</x-filament::button>
                @else
                    <x-filament::button class="mt-4 w-full" color="gray" icon="heroicon-o-printer" x-on:click="window.print()">{{ __('practice.consent.print') }}</x-filament::button>
                @endif
            </div>
        </aside>
    </div>
</x-filament-panels::page>
