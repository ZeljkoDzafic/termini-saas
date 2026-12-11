@php
    use App\Filament\Practice\Resources\Appointments\AppointmentResource;
    use App\Filament\Practice\Support\PracticeLang;

    $bodyHeight = count($hours) * $hourHeight;
    $slotHeight = $hourHeight * $slotMinutes / 60;
    $slotsPerColumn = intdiv(count($hours) * 60, $slotMinutes);
@endphp

<x-filament-panels::page>
    <style>
        /* Tokeni: resources/css/filament/panel.css (--dh-*), pravila: docs/design/DESIGN-SYSTEM.md. */
        .dh-cal { --dh-cal-today: color-mix(in srgb, var(--dh-accent) 6%, transparent); }
        .dh-cal-toolbar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; }
        .dh-cal-nav { display: flex; gap: .375rem; align-items: center; }
        .dh-cal-heading { font-family: var(--dh-font-display); font-size: 1.375rem; font-weight: 650; letter-spacing: -.02em; margin-inline-start: .5rem; color: var(--dh-label); }
        .dh-cal-filters { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .dh-cal-seg { display: inline-flex; gap: 2px; padding: 3px; border-radius: var(--dh-radius-sm); background: var(--dh-fill); }
        .dh-cal-seg button { padding: .3125rem .875rem; border-radius: calc(var(--dh-radius-sm) - 3px); font-size: .8125rem; font-weight: 500; color: var(--dh-label-2); transition: background-color .2s var(--dh-ease), box-shadow .2s var(--dh-ease); }
        .dh-cal-seg button[aria-pressed="true"] { background: var(--dh-surface); color: var(--dh-label); font-weight: 600; box-shadow: 0 1px 3px rgb(0 0 0 / .1), 0 0 0 .5px rgb(0 0 0 / .04); }
        .dark .dh-cal-seg button[aria-pressed="true"] { background: #636366; box-shadow: none; }
        .dh-cal-select { appearance: none; border: 0; border-radius: var(--dh-radius-sm); padding: .4375rem 2rem .4375rem .75rem; font-size: .8125rem; font-weight: 500; color: var(--dh-label); background-color: var(--dh-surface); box-shadow: 0 0 0 1px var(--dh-separator); background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='%2386868b'%3E%3Cpath d='M5.2 7.7a.75.75 0 0 1 1.06.04L10 11.7l3.74-3.96a.75.75 0 1 1 1.1 1.02l-4.3 4.55a.75.75 0 0 1-1.1 0l-4.3-4.55a.75.75 0 0 1 .06-1.06Z'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right .5rem center; background-size: 1rem; }
        .dh-cal-select:focus { outline: none; box-shadow: 0 0 0 1px var(--dh-accent), 0 0 0 4px color-mix(in srgb, var(--dh-accent) 22%, transparent); }
        .dh-cal-meta { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .dh-cal-summary { display: flex; flex-wrap: wrap; gap: 1.5rem; }
        .dh-cal-stat { display: flex; flex-direction: column; gap: .125rem; }
        .dh-cal-stat strong { font-family: var(--dh-font-display); font-size: 1.375rem; line-height: 1.6rem; font-weight: 650; letter-spacing: -.02em; font-variant-numeric: tabular-nums; color: var(--dh-label); }
        .dh-cal-stat span { font-size: .75rem; font-weight: 500; color: var(--dh-label-2); }
        .dh-cal-stat[data-dh-tone] strong { color: var(--dh-tone-text); }
        .dh-cal-legend { display: flex; flex-wrap: wrap; gap: .875rem; font-size: .75rem; color: var(--dh-label-2); }
        .dh-cal-legend span { display: inline-flex; align-items: center; gap: .375rem; }
        .dh-cal-legend i { width: .5rem; height: .5rem; border-radius: 999px; background: var(--dh-tone); }
        .dh-cal-frame { border-radius: var(--dh-radius-lg); overflow: auto; background: var(--dh-surface); box-shadow: 0 0 0 1px var(--dh-separator), var(--dh-shadow-card); max-height: calc(100vh - 15rem); }
        .dh-cal-grid { display: grid; min-width: 100%; }
        .dh-cal-head { position: sticky; top: 0; z-index: 20; background: var(--dh-glass); -webkit-backdrop-filter: var(--dh-blur); backdrop-filter: var(--dh-blur); box-shadow: inset 0 -1px 0 var(--dh-separator); padding: .75rem .875rem .625rem; text-align: start; }
        .dh-cal-head-title { font-weight: 600; font-size: .875rem; letter-spacing: -.005em; color: var(--dh-label); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .dh-cal-head.is-today .dh-cal-head-title { color: var(--dh-accent); }
        .dh-cal-head-day { display: inline-grid; place-items: center; min-width: 1.75rem; height: 1.75rem; padding-inline: .375rem; margin-inline-start: .25rem; border-radius: 999px; font-variant-numeric: tabular-nums; }
        .dh-cal-head.is-today .dh-cal-head-day { background: var(--dh-red); color: #fff; }
        .dh-cal-head-sub { font-size: .75rem; color: var(--dh-label-3); margin-top: .125rem; }
        .dh-cal-head button { text-align: start; width: 100%; border-radius: var(--dh-radius-xs); }
        .dh-cal-corner { position: sticky; top: 0; left: 0; z-index: 30; background: var(--dh-glass); -webkit-backdrop-filter: var(--dh-blur); backdrop-filter: var(--dh-blur); box-shadow: inset 0 -1px 0 var(--dh-separator); }
        .dh-cal-gutter { position: sticky; left: 0; z-index: 10; background: var(--dh-surface); }
        .dh-cal-hour { position: absolute; right: .625rem; font-size: .6875rem; font-weight: 500; font-variant-numeric: tabular-nums; color: var(--dh-label-3); transform: translateY(-50%); }
        .dh-cal-col { position: relative; box-shadow: inset 1px 0 0 var(--dh-separator); background-image:
            linear-gradient(to bottom, var(--dh-separator) 1px, transparent 1px),
            linear-gradient(to bottom, color-mix(in srgb, var(--dh-separator) 45%, transparent) 1px, transparent 1px);
            background-size: 100% {{ $hourHeight }}px, 100% {{ $hourHeight / 2 }}px; }
        .dh-cal-col.is-today { background-color: var(--dh-cal-today); }
        .dh-cal-slot { position: absolute; left: 3px; right: 3px; display: block; border-radius: var(--dh-radius-xs); transition: background-color .12s var(--dh-ease); }
        .dh-cal-slot:hover { background: color-mix(in srgb, var(--dh-accent) 8%, transparent); }
        .dh-cal-col.is-drop { background: color-mix(in srgb, var(--dh-accent) 7%, transparent); }
        .dh-cal-event[draggable="true"] { cursor: grab; }
        .dh-cal-event.is-dragging { opacity: .45; }
        .dh-cal-slot:hover::after { content: attr(data-time); position: absolute; left: .5rem; top: .1875rem; font-size: .6875rem; font-weight: 600; color: var(--dh-accent); }
        .dh-cal-event { border: 0; outline: 0; position: absolute; z-index: 5; display: flex; flex-direction: column; overflow: hidden; border-radius: var(--dh-radius-sm); padding: .25rem .5rem .25rem .625rem; font-size: .75rem; line-height: 1rem; background: color-mix(in srgb, var(--dh-tone) var(--dh-tone-mix), var(--dh-surface)); color: var(--dh-tone-text); box-shadow: inset 3px 0 0 var(--dh-tone); transition: transform .15s var(--dh-ease), box-shadow .15s var(--dh-ease); }
        .dh-cal-event:hover { z-index: 6; transform: translateY(-1px); box-shadow: inset 3px 0 0 var(--dh-tone), 0 8px 24px -10px rgb(0 0 0 / .35); }
        .dh-cal-event--requested, .dh-cal-event--held { background-image: repeating-linear-gradient(135deg, transparent 0 5px, color-mix(in srgb, var(--dh-tone) 10%, transparent) 5px 10px); }
        .dh-cal-event--completed { opacity: .72; }
        .dh-cal-event[data-dh-provider] { box-shadow: inset 3px 0 0 var(--dh-tone), inset -4px 0 0 var(--dh-provider); padding-inline-end: .625rem; }
        .dh-cal-event[data-dh-provider]:hover { box-shadow: inset 3px 0 0 var(--dh-tone), inset -4px 0 0 var(--dh-provider), 0 8px 24px -10px rgb(0 0 0 / .35); }
        .dh-cal-dot { display: inline-block; width: .5rem; height: .5rem; border-radius: 999px; margin-inline-end: .375rem; vertical-align: .05em; flex: none; }
        .dh-cal-head[data-dh-provider] { box-shadow: inset 0 -1px 0 var(--dh-separator), inset 0 3px 0 var(--dh-provider); }
        .dh-cal-event-line { display: flex; gap: .375rem; min-width: 0; white-space: nowrap; }
        .dh-cal-event-time { font-variant-numeric: tabular-nums; opacity: .8; flex: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .dh-cal-phase { position: absolute; inset-inline: 0; z-index: 0; pointer-events: none; background-image: repeating-linear-gradient(45deg, transparent 0 4px, color-mix(in srgb, var(--dh-tone) 22%, transparent) 4px 8px); opacity: .7; }
        .dh-cal-event > :not(.dh-cal-phase) { position: relative; z-index: 1; }
        .dh-cal-event-patient { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--dh-label); }
        .dh-cal-event-dot { display: inline-block; flex: none; width: .5rem; height: .5rem; margin-block: .25rem; margin-inline-end: .25rem; border-radius: 9999px; background: var(--dh-service); }
        .dh-cal-event-meta { opacity: .85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .dh-cal-event.is-compact { justify-content: center; padding-block: 0; }
        .dh-cal-now { position: absolute; left: 0; right: 0; z-index: 7; height: 2px; background: var(--dh-red); pointer-events: none; }
        .dh-cal-now::before { content: ""; position: absolute; left: -4px; top: -4px; width: 10px; height: 10px; border-radius: 999px; background: var(--dh-red); }
        .dh-cal-empty { padding: 3rem 1rem; text-align: center; color: var(--dh-label-2); }
        .dh-cal-hint { font-size: .75rem; color: var(--dh-label-3); }
    </style>

    <div class="dh-cal flex flex-col gap-4">
        {{-- Toolbar --}}
        <div class="dh-cal-toolbar">
            <div class="dh-cal-nav">
                <x-filament::icon-button icon="heroicon-m-chevron-left" wire:click="previous" :label="__('practice.calendar.previous')" color="gray" />
                <x-filament::button size="sm" color="gray" outlined wire:click="goToday" :disabled="$isToday">
                    {{ __('practice.calendar.today') }}
                </x-filament::button>
                <x-filament::icon-button icon="heroicon-m-chevron-right" wire:click="next" :label="__('practice.calendar.next')" color="gray" />
                <span class="dh-cal-heading">{{ $heading }}</span>
                <x-filament::loading-indicator class="h-5 w-5 text-gray-400" wire:loading />
            </div>

            <div class="dh-cal-filters">
                <div class="dh-cal-seg" role="group">
                    <button type="button" wire:click="setMode('day')" aria-pressed="{{ $mode === 'day' ? 'true' : 'false' }}">{{ __('practice.calendar.day') }}</button>
                    <button type="button" wire:click="setMode('week')" aria-pressed="{{ $mode === 'week' ? 'true' : 'false' }}">{{ __('practice.calendar.week') }}</button>
                    <button type="button" wire:click="setMode('month')" aria-pressed="{{ $mode === 'month' ? 'true' : 'false' }}">{{ __('practice.calendar.month') }}</button>
                </div>

                @if (count($locations) > 1)
                    <select class="dh-cal-select" wire:model.live="location" aria-label="{{ __('practice.calendar.location') }}">
                        @foreach ($locations as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                @endif

                @if ($myProviderId)
                    <div class="dh-cal-seg" role="group">
                        <button type="button" wire:click="$set('provider', null)" aria-pressed="{{ $provider === null ? 'true' : 'false' }}">{{ __('practice.my_day.everyone') }}</button>
                        <button type="button" wire:click="$set('provider', '{{ $myProviderId }}')" aria-pressed="{{ $provider === $myProviderId ? 'true' : 'false' }}">{{ __('practice.my_day.only_mine') }}</button>
                    </div>
                @endif

                <select class="dh-cal-select" wire:model.live="provider" aria-label="{{ __('practice.appointment.fields.provider') }}">
                    <option value="">{{ __('practice.calendar.all_providers') }}</option>
                    @foreach ($providers as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Sazetak --}}
        <div class="dh-cal-meta">
            <div class="dh-cal-summary">
                <div class="dh-cal-stat"><strong>{{ $summary['total'] }}</strong><span>{{ __('practice.calendar.summary_total') }}</span></div>
                <div class="dh-cal-stat" @if ($summary['requested'] > 0) data-dh-tone="orange" @endif><strong>{{ $summary['requested'] }}</strong><span>{{ __('practice.calendar.summary_requested') }}</span></div>
                <div class="dh-cal-stat" data-dh-tone="blue"><strong>{{ $summary['confirmed'] }}</strong><span>{{ __('practice.calendar.summary_confirmed') }}</span></div>
                <div class="dh-cal-stat" data-dh-tone="green"><strong>{{ $summary['arrived'] }}</strong><span>{{ __('practice.calendar.summary_arrived') }}</span></div>
                <div class="dh-cal-stat"><strong>{{ $summary['done'] }}</strong><span>{{ __('practice.calendar.summary_done') }}</span></div>
            </div>
            <div class="dh-cal-legend">
                @foreach ($legend as $item)
                    <span data-dh-tone="{{ $item['tone'] }}"><i></i>{{ $item['label'] }}</span>
                @endforeach
            </div>
        </div>

        {{-- Mreza --}}
        @if ($location === null)
            <div class="dh-cal-frame dh-cal-empty">{{ __('practice.calendar.no_location') }}</div>
        @elseif ($mode === 'month')
            {{-- Mjesecni pregled: broj termina po danu i prvi pacijenti; klik otvara dan. --}}
            <div class="dh-cal-frame" style="padding: 0">
                <div style="display: grid; grid-template-columns: repeat(7, minmax(0, 1fr));">
                    @foreach (array_slice($columns, 0, 7) as $head)
                        <div class="px-3 py-2 text-xs font-semibold uppercase tracking-wide" style="color: var(--dh-label-2); border-bottom: 1px solid var(--dh-separator)">{{ $head['label'] }}</div>
                    @endforeach
                    @foreach ($columns as $day)
                        @php
                            $dayEvents = $events[$day['key']] ?? [];
                            $inMonth = (int) \Carbon\CarbonImmutable::parse($day['date'])->month === $monthNumber;
                        @endphp
                        <button type="button" wire:click="openDay('{{ $day['date'] }}')"
                                class="flex min-h-[7.5rem] flex-col gap-1 p-2 text-left transition hover:bg-black/[.02]"
                                style="border-bottom: 1px solid var(--dh-separator); border-right: 1px solid var(--dh-separator); {{ $inMonth ? '' : 'opacity: .45;' }}">
                            <span class="flex items-center justify-between">
                                <span @class(['flex h-7 w-7 items-center justify-center rounded-full text-sm font-semibold tabular-nums', 'text-white' => $day['today']])
                                      @if ($day['today']) style="background: var(--dh-accent)" @endif>{{ $day['day'] }}</span>
                                @if (count($dayEvents) > 0)
                                    <span class="text-xs font-semibold" style="color: var(--dh-label-2)">{{ count($dayEvents) }}</span>
                                @endif
                            </span>
                            @foreach (array_slice($dayEvents, 0, 3) as $event)
                                <span class="truncate rounded-md px-1.5 py-0.5 text-xs" data-dh-tone="{{ $event['tone'] }}" style="background: var(--dh-tone-soft); color: var(--dh-tone-text)">
                                    {{ \Illuminate\Support\Str::before($event['time'], ' ') }} {{ $event['patient'] }}
                                </span>
                            @endforeach
                            @if (count($dayEvents) > 3)
                                <span class="text-xs" style="color: var(--dh-label-3)">+{{ count($dayEvents) - 3 }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        @else
            <div class="dh-cal-frame">
                <div class="dh-cal-grid" style="grid-template-columns: 4rem repeat({{ count($columns) }}, minmax({{ $mode === 'week' ? '8.5rem' : '11rem' }}, 1fr));">
                    {{-- Zaglavlje --}}
                    <div class="dh-cal-corner"></div>
                    @foreach ($columns as $column)
                        <div @class(['dh-cal-head', 'is-today' => $column['today'] && $mode === 'week'])
                             @if (! empty($column['color'])) data-dh-provider style="--dh-provider: {{ $column['color'] }}" @endif>
                            @if ($mode === 'week')
                                <button type="button" wire:click="openDay('{{ $column['date'] }}')">
                                    <div class="dh-cal-head-title">{{ $column['label'] }}<span class="dh-cal-head-day">{{ $column['day'] }}</span></div>
                                    <div class="dh-cal-head-sub">{{ PracticeLang::choice('practice.calendar.appointments_count', count($events[$column['key']] ?? [])) }}</div>
                                </button>
                            @else
                                <div class="dh-cal-head-title" title="{{ $column['label'] }}">@if (! empty($column['color']))<span class="dh-cal-dot" style="background: {{ $column['color'] }}" aria-hidden="true"></span>@endif{{ $column['label'] }}</div>
                                <div class="dh-cal-head-sub">{{ $column['sublabel'] }} · {{ PracticeLang::choice('practice.calendar.appointments_count', count($events[$column['key']] ?? [])) }}</div>
                            @endif
                        </div>
                    @endforeach

                    {{-- Sati --}}
                    <div class="dh-cal-gutter" style="height: {{ $bodyHeight }}px; position: sticky;">
                        <div style="position: relative; height: 100%;">
                            @foreach ($hours as $i => $hour)
                                <span class="dh-cal-hour" style="top: {{ $i === 0 ? 8 : $i * $hourHeight }}px">{{ sprintf('%02d:00', $hour) }}</span>
                            @endforeach
                        </div>
                    </div>

                    {{-- Kolone --}}
                    @foreach ($columns as $column)
                        <div @class(['dh-cal-col', 'is-today' => $column['today'] && $mode === 'week']) style="height: {{ $bodyHeight }}px"
                             x-data="{ over: false }"
                             x-bind:class="{ 'is-drop': over }"
                             x-on:dragover.prevent="if (event.dataTransfer.types.includes('text/dh-appointment')) { over = true; event.dataTransfer.dropEffect = 'move' }"
                             x-on:dragleave="over = false"
                             x-on:drop.prevent="
                                over = false;
                                const id = event.dataTransfer.getData('text/dh-appointment');
                                if (! id) return;
                                const offset = Number(event.dataTransfer.getData('text/dh-offset') || 0);
                                const y = event.clientY - $el.getBoundingClientRect().top - offset;
                                const step = {{ $slotMinutes }};
                                const minutes = Math.max(0, Math.round((y / {{ $hourHeight }} * 60) / step) * step) + {{ $startHour * 60 }};
                                const time = String(Math.floor(minutes / 60) % 24).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
                                $wire.moveAppointment(id, @js($column['key']), time);
                             ">
                            @if ($canCreate)
                                @for ($s = 0; $s < $slotsPerColumn; $s++)
                                    @php
                                        $minutes = $startHour * 60 + $s * $slotMinutes;
                                        $time = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
                                    @endphp
                                    <a class="dh-cal-slot"
                                       style="top: {{ $s * $slotHeight }}px; height: {{ $slotHeight }}px"
                                       data-time="{{ $time }}"
                                       title="{{ __('practice.calendar.new_at', ['time' => $time]) }}"
                                       href="{{ AppointmentResource::getUrl('create', array_filter(['date' => $column['date'], 'time' => $time, 'location' => $location, 'provider' => $column['provider']])) }}"
                                       wire:navigate></a>
                                @endfor
                            @endif

                            @foreach ($events[$column['key']] ?? [] as $event)
                                {{-- wire:navigate presrece mousedown i ne da HTML5 prevlacenje, pa ga dobijaju samo nepomicni termini. --}}
                                <a href="{{ $event['url'] }}"
                                   @unless ($event['movable']) wire:navigate @endunless
                                   @if ($event['movable'])
                                       draggable="true"
                                       x-on:dragstart="event.dataTransfer.setData('text/dh-appointment', @js($event['id'])); event.dataTransfer.setData('text/dh-offset', String(event.offsetY)); event.dataTransfer.effectAllowed = 'move'; $el.classList.add('is-dragging')"
                                       x-on:dragend="$el.classList.remove('is-dragging')"
                                   @endif
                                   @class(['dh-cal-event', $event['class'], 'is-compact' => $event['compact']])
                                   data-dh-tone="{{ $event['tone'] }}"
                                   @if ($event['color']) data-dh-provider @endif
                                   style="@if ($event['color']) --dh-provider: {{ $event['color'] }}; @endif top: {{ $event['top'] }}px; height: {{ $event['height'] }}px; left: calc({{ $event['lane'] }} * (100% - 6px) / {{ $event['lanes'] }} + 3px); width: calc((100% - 6px) / {{ $event['lanes'] }} - 2px);"
                                   title="{{ $event['time'] }} · {{ $event['patient'] }} · {{ $event['service'] }} · {{ $event['status'] }}">
                                    @foreach ($event['passive'] as $segment)
                                        <span class="dh-cal-phase" style="top: {{ $segment['top'] }}%; height: {{ $segment['height'] }}%" title="{{ PracticeLang::t('practice.calendar.passive_phase') }}"></span>
                                    @endforeach
                                    @if ($mode === 'week')
                                        {{-- Uska kolona: ime prvo (vrijeme se vidi iz polozaja), detalji u title. --}}
                                        @if (! empty($event['serviceColor']))<span class="dh-cal-event-dot" style="--dh-service: {{ $event['serviceColor'] }}" title="{{ $event['service'] }}"></span>@endif<span class="dh-cal-event-patient">{{ $event['patient'] }}</span>
                                        @if (! $event['compact'] && $event['height'] >= 40)
                                            <span class="dh-cal-event-time">{{ $event['time'] }}</span>
                                            @if ($event['lanes'] === 1 && $event['height'] >= 50)
                                                <span class="dh-cal-event-meta">{{ $event['provider'] ?? $event['service'] }}</span>
                                            @endif
                                        @endif
                                    @else
                                        {{-- Dva reda (2 x 16px + padding) staju tek od ~40px; kraci termin (npr. 30 min)
                                             ima uslugu u istom redu iza imena, umjesto odsjecenog drugog reda. --}}
                                        @php($twoLines = ! $event['compact'] && $event['height'] >= 40)
                                        <span class="dh-cal-event-line">
                                            <span class="dh-cal-event-time">{{ $event['time'] }}</span>
                                            @if (! empty($event['serviceColor']))<span class="dh-cal-event-dot" style="--dh-service: {{ $event['serviceColor'] }}" title="{{ $event['service'] }}"></span>@endif<span class="dh-cal-event-patient">{{ $event['patient'] }}</span>
                                            @if (! $twoLines && ! $event['compact'] && $event['service'] !== '')
                                                <span class="dh-cal-event-meta">· {{ $event['service'] }}</span>
                                            @endif
                                        </span>
                                        @if ($twoLines)
                                            <span class="dh-cal-event-meta">{{ $event['service'] }}</span>
                                        @endif
                                    @endif
                                </a>
                            @endforeach

                            @if ($nowOffset !== null && ($mode === 'day' ? $column['today'] : $column['key'] === $nowColumn))
                                <div class="dh-cal-now" style="top: {{ $nowOffset }}px" aria-label="{{ __('practice.calendar.now') }}"></div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            @if ($mode === 'day' && count($columns) === 1)
                <p class="dh-cal-hint">{{ __('practice.calendar.no_providers') }}</p>
            @elseif ($canCreate)
                <p class="dh-cal-hint">{{ __('practice.calendar.click_hint') }} {{ __('practice.calendar.drag_hint') }}</p>
            @endif
        @endif
    </div>
</x-filament-panels::page>
