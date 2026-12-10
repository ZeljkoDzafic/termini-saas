<x-filament-panels::page>
    <p class="text-sm text-gray-500">{{ $applying ? __('retention.apply_on') : __('retention.apply_off') }}</p>

    <x-filament::section>
        @forelse ($rows as $row)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 py-3 last:border-0 dark:border-white/5" data-retention-row>
                <p class="font-semibold text-gray-950 dark:text-white">{{ $row['organization'] }}</p>
                <p class="text-sm text-gray-500">
                    {{ __('retention.marked') }}: {{ $row['marked'] }}
                    · {{ __('retention.eligible') }}: {{ $row['eligible'] }}
                    · {{ __('retention.flagged') }}: {{ $row['flagged'] }}
                    @if ($row['next_retain_until']) · {{ __('retention.next') }}: {{ \Illuminate\Support\Carbon::parse($row['next_retain_until'])->format('d.m.Y') }} @endif
                </p>
            </div>
        @empty
            <p class="text-sm text-gray-500">{{ __('retention.empty') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
