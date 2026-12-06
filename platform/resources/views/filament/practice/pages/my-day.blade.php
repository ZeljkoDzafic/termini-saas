<x-filament-panels::page>
    @if (! $provider)
        <div class="dh-card" style="padding: 2.5rem; text-align: center;">
            <x-filament::icon icon="heroicon-o-sun" class="mx-auto h-10 w-10 text-amber-500" />
            <h2 class="mt-4 text-xl font-semibold text-gray-950 dark:text-white">{{ __('practice.my_day.no_provider_title') }}</h2>
            <p class="mx-auto mt-2 max-w-lg text-sm text-gray-500">{{ __('practice.my_day.no_provider_body') }}</p>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach (['total' => 'blue', 'waiting' => 'orange', 'done' => 'green'] as $key => $tone)
                <div class="dh-card" style="padding: 1.25rem 1.5rem;" data-dh-tone="{{ $tone }}">
                    <p class="text-3xl font-bold tabular-nums" style="color: var(--dh-tone-text)">{{ $counts[$key] }}</p>
                    <p class="text-sm text-gray-500">{{ __('practice.my_day.count_'.$key) }}</p>
                </div>
            @endforeach
        </div>

        @if ($next)
            <div class="dh-card" style="padding: 1.5rem;">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __('practice.my_day.next') }}</p>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p class="text-2xl font-bold text-gray-950 dark:text-white">{{ $next['time'] }} · {{ $next['patient'] }}</p>
                        <p class="text-gray-500">{{ $next['service'] }}</p>
                    </div>
                    <div class="flex gap-2">
                        @if ($next['record_url'])
                            <x-filament::button tag="a" :href="$next['record_url']" color="gray" icon="heroicon-o-identification">{{ __('practice.my_day.open_record') }}</x-filament::button>
                        @endif
                        @if ($next['status'] === 'checked_in' || $next['status'] === 'confirmed')
                            <x-filament::button wire:click="advance('{{ $next['id'] }}', 'in_progress')" color="success" icon="heroicon-o-play">{{ __('practice.appointment.actions.start') }}</x-filament::button>
                        @elseif ($next['status'] === 'in_progress')
                            <x-filament::button wire:click="advance('{{ $next['id'] }}', 'completed')" icon="heroicon-o-check-badge">{{ __('practice.appointment.actions.complete') }}</x-filament::button>
                        @endif
                    </div>
                </div>
                @if ($next['alerts'] !== [])
                    <div class="mt-4 rounded-xl bg-danger-50 px-4 py-3 text-sm text-danger-800 ring-1 ring-danger-200 dark:bg-danger-500/10 dark:text-danger-300" role="alert">
                        <strong>{{ __('practice.my_day.alerts') }}:</strong> {{ implode(', ', $next['alerts']) }}
                    </div>
                @endif
            </div>
        @endif

        <div class="dh-card" style="padding: 0.5rem 0;" wire:poll.30s>
            @forelse ($items as $item)
                <div class="flex flex-wrap items-center gap-4 px-6 py-3.5 {{ ! $loop->last ? 'border-b border-gray-950/5 dark:border-white/5' : '' }}" wire:key="md-{{ $item['id'] }}">
                    <div class="w-24 shrink-0 tabular-nums">
                        <p class="font-semibold text-gray-950 dark:text-white">{{ $item['time'] }}</p>
                        <p class="text-xs text-gray-400">{{ $item['end'] }}</p>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-gray-950 dark:text-white">
                            @if ($item['record_url'])<a href="{{ $item['record_url'] }}" class="hover:underline">{{ $item['patient'] }}</a>@else{{ $item['patient'] }}@endif
                            @if ($item['alerts'] !== [])<span class="ml-1 text-danger-600" title="{{ implode(', ', $item['alerts']) }}">⚠︎</span>@endif
                        </p>
                        <p class="text-sm text-gray-500">{{ $item['service'] }}</p>
                    </div>
                    <span class="dh-pill" data-dh-tone="{{ $item['tone'] }}">{{ $item['status_label'] }}</span>
                    @if ($item['status'] === 'confirmed')
                        <x-filament::button size="sm" color="info" wire:click="advance('{{ $item['id'] }}', 'checked_in')">{{ __('practice.appointment.actions.check_in') }}</x-filament::button>
                    @elseif ($item['status'] === 'checked_in')
                        <x-filament::button size="sm" color="success" wire:click="advance('{{ $item['id'] }}', 'in_progress')">{{ __('practice.appointment.actions.start') }}</x-filament::button>
                    @elseif ($item['status'] === 'in_progress')
                        <x-filament::button size="sm" wire:click="advance('{{ $item['id'] }}', 'completed')">{{ __('practice.appointment.actions.complete') }}</x-filament::button>
                    @endif
                </div>
            @empty
                <p class="px-6 py-10 text-center text-gray-500">{{ __('practice.my_day.empty') }}</p>
            @endforelse
        </div>

        @if ($calendarUrl)
            <p class="text-sm"><a href="{{ $calendarUrl }}" class="font-medium text-primary-600 hover:underline">{{ __('practice.my_day.my_calendar') }} →</a></p>
        @endif
    @endif
</x-filament-panels::page>
