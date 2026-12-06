@php
    $findings = \App\Domain\Clinical\Odontogram\OdontogramFinding::cases();
    $history = $this->toothHistory();
    $canRecord = $this->canRecord();
@endphp
<x-filament-panels::page>
    <div class="dh-card" style="padding: 1.25rem 1.5rem;">
        <div class="flex flex-wrap items-end gap-4">
            <div>
                <label for="odontogram-as-of" class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('practice.odontogram.as_of') }}</label>
                <input type="date" id="odontogram-as-of" wire:model.live="asOf" max="{{ now()->toDateString() }}"
                       class="mt-1 block rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100" />
            </div>
            @if ($showDentitionToggle)
                <div>
                    <label for="odontogram-dentition" class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('practice.odontogram.dentition') }}</label>
                    <select id="odontogram-dentition" wire:model.live="dentition" class="mt-1 block rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                        <option value="{{ \App\Enums\Dentition::Permanent->value }}">{{ __('practice.odontogram.permanent') }}</option>
                        <option value="{{ \App\Enums\Dentition::Primary->value }}">{{ __('practice.odontogram.primary') }}</option>
                    </select>
                </div>
            @endif
            <p class="ml-auto text-sm text-gray-500">{{ __('practice.odontogram.click_hint') }}</p>
        </div>

        <div class="mt-4 overflow-x-auto">
            <x-odontogram.teeth class="min-w-[760px]" :teeth="$this->visualTeeth()" :dentition="\App\Enums\Dentition::from($dentition)" :interactive="true" :selected="$selectedTooth" />
        </div>

        <div class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-xs text-gray-600 dark:text-gray-400">
            @foreach ($findings as $item)
                <span class="flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded-sm" style="background: {{ $item->color() }}"></span>{{ $item->label() }}</span>
            @endforeach
            <span class="flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded-sm border border-dashed border-gray-500"></span>{{ __('practice.odontogram.planned') }}</span>
        </div>
    </div>

    @if ($selectedTooth)
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="dh-card" style="padding: 1.5rem;">
                <h3 class="text-lg font-semibold text-gray-950 dark:text-white">{{ __('practice.odontogram.tooth', ['code' => $selectedTooth]) }}</h3>
                @if ($canRecord)
                    <form wire:submit="recordFinding" class="mt-4 space-y-4">
                        <div class="grid grid-cols-3 gap-2">
                            @foreach ($findings as $item)
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-sm ring-1 ring-gray-950/10 has-[:checked]:bg-primary-50 has-[:checked]:ring-primary-500 dark:ring-white/10">
                                    <input type="radio" wire:model.live="finding" value="{{ $item->value }}" class="sr-only">
                                    <span class="inline-block h-3 w-3 shrink-0 rounded-sm" style="background: {{ $item->color() }}"></span>{{ $item->label() }}
                                </label>
                            @endforeach
                        </div>
                        @if (\App\Domain\Clinical\Odontogram\OdontogramFinding::tryFrom($finding)?->isSurfaceLevel())
                            <div>
                                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('practice.odontogram.surfaces') }}</p>
                                <div class="flex gap-2">
                                    @foreach (['M', 'O', 'D', 'B', 'L', 'I'] as $s)
                                        <label class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-lg text-sm font-semibold ring-1 ring-gray-950/10 has-[:checked]:bg-primary-600 has-[:checked]:text-white dark:ring-white/10" title="{{ __('practice.odontogram.surface_'.$s) }}">
                                            <input type="checkbox" wire:model="surfaces" value="{{ $s }}" class="sr-only">{{ $s }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <div class="flex gap-2">
                            @foreach (['observed', 'planned', 'completed'] as $st)
                                <label class="cursor-pointer rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 ring-gray-950/10 has-[:checked]:bg-gray-950 has-[:checked]:text-white dark:ring-white/10">
                                    <input type="radio" wire:model="findingStatus" value="{{ $st }}" class="sr-only">{{ __('practice.odontogram.status_'.$st) }}
                                </label>
                            @endforeach
                        </div>
                        <input type="text" wire:model="note" placeholder="{{ __('practice.odontogram.note') }}" class="block w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800">
                        <x-filament::button type="submit" icon="heroicon-o-plus">{{ __('practice.odontogram.record') }}</x-filament::button>
                    </form>
                @else
                    <p class="mt-3 text-sm text-gray-500">{{ __('practice.odontogram.read_only') }}</p>
                @endif
            </div>
            <div class="dh-card" style="padding: 1.5rem;">
                <h3 class="text-lg font-semibold text-gray-950 dark:text-white">{{ __('practice.odontogram.history') }}</h3>
                <ul class="mt-3 divide-y divide-gray-950/5 dark:divide-white/5">
                    @forelse ($history as $row)
                        <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                            <span><span class="font-medium text-gray-950 dark:text-white">{{ $row['label'] }}</span>
                                @if ($row['status'] !== '')<span class="text-gray-500"> · {{ __('practice.odontogram.status_'.$row['status']) }}</span>@endif</span>
                            <span class="shrink-0 text-xs text-gray-500">{{ $row['date'] }}@if ($row['author'] !== '') · {{ $row['author'] }}@endif</span>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-gray-500">{{ __('practice.odontogram.no_history') }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
    @endif
</x-filament-panels::page>
