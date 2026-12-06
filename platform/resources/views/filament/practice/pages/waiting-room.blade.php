@php
    use App\Filament\Practice\Support\PracticeLang;
    $columns = [
        'expected' => ['tone' => 'blue', 'next' => 'checked_in', 'action' => 'practice.appointment.actions.check_in'],
        'waiting' => ['tone' => 'orange', 'next' => 'in_progress', 'action' => 'practice.appointment.actions.start'],
        'with_doctor' => ['tone' => 'green', 'next' => 'completed', 'action' => 'practice.appointment.actions.complete'],
        'done' => ['tone' => 'gray', 'next' => null, 'action' => null],
    ];
@endphp

<x-filament-panels::page>
    <style>
        .dh-wr { display: grid; gap: 1rem; grid-template-columns: repeat(4, minmax(0, 1fr)); }
        @media (max-width: 1100px) { .dh-wr { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .dh-wr { grid-template-columns: 1fr; } }
        .dh-wr-col { background: var(--dh-fill-soft); border-radius: var(--dh-radius-lg); padding: .75rem; display: flex; flex-direction: column; gap: .5rem; min-height: 14rem; }
        .dh-wr-head { display: flex; align-items: center; justify-content: space-between; padding: .25rem .375rem .5rem; }
        .dh-wr-head h3 { display: flex; align-items: center; gap: .5rem; font-weight: 650; font-size: .9375rem; color: var(--dh-label); }
        .dh-wr-head h3 i { width: .5rem; height: .5rem; border-radius: 999px; background: var(--dh-tone); }
        .dh-wr-count { font-family: var(--dh-font-display); font-size: 1.25rem; font-weight: 650; font-variant-numeric: tabular-nums; color: var(--dh-tone-text, var(--dh-label)); }
        .dh-wr-card { background: var(--dh-surface); border-radius: var(--dh-radius-md); padding: .75rem .875rem; box-shadow: 0 0 0 1px var(--dh-separator), var(--dh-shadow-card); display: flex; flex-direction: column; gap: .375rem; }
        .dh-wr-top { display: flex; justify-content: space-between; gap: .5rem; align-items: baseline; }
        .dh-wr-name { font-weight: 650; color: var(--dh-label); }
        .dh-wr-time { font-variant-numeric: tabular-nums; font-size: .8125rem; color: var(--dh-label-2); }
        .dh-wr-meta { font-size: .8125rem; color: var(--dh-label-2); }
        .dh-wr-since { font-size: .75rem; font-weight: 600; color: var(--dh-tone-text); }
        .dh-wr-btn { margin-top: .25rem; align-self: flex-start; border-radius: var(--dh-radius-sm); padding: .3125rem .75rem; font-size: .8125rem; font-weight: 600; background: var(--dh-tone); color: #fff; transition: transform .1s; }
        .dh-wr-btn:active { transform: scale(.97); }
        .dh-wr-empty { padding: 1.5rem .5rem; text-align: center; font-size: .8125rem; color: var(--dh-label-3); }
    </style>

    <div wire:poll.10s class="flex flex-col gap-4">
        @if ($myProviderId)
            <div class="inline-flex w-fit gap-0.5 rounded-xl p-[3px]" style="background: var(--dh-fill)" role="group">
                @foreach ([false => __('practice.my_day.everyone'), true => __('practice.my_day.only_mine')] as $value => $label)
                    <button type="button" wire:click="$set('mine', {{ $value ? 'true' : 'false' }})"
                            class="rounded-lg px-3.5 py-1.5 text-sm font-medium"
                            @if ($mine === (bool) $value) style="background: var(--dh-surface); box-shadow: 0 1px 3px rgb(0 0 0 / .1)" @endif
                            aria-pressed="{{ $mine === (bool) $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        @endif
        @if (count($locations) > 1)
            <select wire:model.live="location" class="w-fit rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
                @foreach ($locations as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        @endif

        @if ($board)
            <div class="dh-wr">
                @foreach ($columns as $key => $column)
                    <section class="dh-wr-col" data-dh-tone="{{ $column['tone'] }}">
                        <div class="dh-wr-head">
                            <h3><i></i>{{ PracticeLang::t('practice.waiting_room.'.$key) }}</h3>
                            <span class="dh-wr-count">{{ count($board[$key]) }}</span>
                        </div>
                        @forelse ($board[$key] as $card)
                            <article class="dh-wr-card" wire:key="wr-{{ $card['id'] }}">
                                <div class="dh-wr-top">
                                    <span class="dh-wr-name">{{ $card['label'] }}</span>
                                    <span class="dh-wr-time">{{ $card['time'] }}</span>
                                </div>
                                <span class="dh-wr-meta">{{ $card['service'] }}@if ($card['provider']) · {{ $card['provider'] }}@endif</span>
                                @if ($key === 'waiting' && $card['since_minutes'] !== null && $card['since_minutes'] > 0 && $card['since_minutes'] <= 240)
                                    <span class="dh-wr-since">{{ PracticeLang::t('practice.waiting_room.minutes_waiting', ['minutes' => $card['since_minutes']]) }}</span>
                                @endif
                                @if ($column['next'])
                                    <button type="button" class="dh-wr-btn" wire:click="advance('{{ $card['id'] }}', '{{ $column['next'] }}')" wire:loading.attr="disabled">
                                        {{ PracticeLang::t($column['action']) }}
                                    </button>
                                @endif
                            </article>
                        @empty
                            <p class="dh-wr-empty">{{ PracticeLang::t('practice.waiting_room.empty_column') }}</p>
                        @endforelse
                    </section>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
