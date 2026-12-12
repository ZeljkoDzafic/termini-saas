@php
    use App\Filament\Practice\Support\PracticeLang;
    $tone = ['free' => 'gray', 'reserved' => 'blue', 'arrived' => 'orange', 'seated' => 'green', 'completed' => 'slate'];
@endphp

<x-filament-panels::page>
    <style>
        .tf-grid { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); }
        .tf-card { border-radius: .75rem; padding: .75rem; background: var(--dh-surface, #fff); box-shadow: 0 0 0 1px rgb(0 0 0 / .08); display: flex; flex-direction: column; gap: .25rem; }
        .tf-card[data-status="reserved"] { box-shadow: 0 0 0 2px #3b82f6; }
        .tf-card[data-status="arrived"] { box-shadow: 0 0 0 2px #f59e0b; }
        .tf-card[data-status="seated"] { box-shadow: 0 0 0 2px #16a34a; background: rgb(22 163 74 / .06); }
        .tf-card[data-status="completed"] { opacity: .65; }
        .tf-head { display: flex; justify-content: space-between; font-weight: 650; }
        .tf-meta { font-size: .75rem; color: #78716c; }
        .tf-badge { font-size: .6875rem; font-weight: 700; text-transform: uppercase; letter-spacing: .02em; }
        .tf-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .tf-table th, .tf-table td { padding: .5rem .5rem; text-align: left; border-bottom: 1px solid rgb(0 0 0 / .06); vertical-align: top; }
        .tf-map { position: relative; width: 100%; aspect-ratio: 2 / 1; min-height: 18rem; border-radius: .75rem; box-shadow: inset 0 0 0 1px rgb(0 0 0 / .1); margin-bottom: .75rem; }
        .tf-map .tf-card { position: absolute; transform: translate(-50%, -50%); min-width: 6.5rem; max-width: 10rem; }
        .tf-btn { font-size: .75rem; font-weight: 600; padding: .25rem .625rem; border-radius: .5rem; box-shadow: 0 0 0 1px rgb(0 0 0 / .15); }
    </style>

    <div wire:poll.15s class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center gap-3">
            @if (count($locations) > 1)
                <select wire:model.live="location" class="rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
                    @foreach ($locations as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            @endif
            <input type="date" wire:model.live="date" aria-label="{{ __('tables.manage.date') }}" class="rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
            <select wire:model.live="shift" aria-label="{{ __('tables.floor.shift') }}" class="rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
                <option value="">{{ __('tables.floor.all_day') }}</option>
                @foreach ($shifts as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>

        @if ($locations === [])
            <p class="text-sm text-gray-600">{{ __('tables.floor.not_enabled') }}</p>
        @else
            {{-- Kapacitet po smjeni --}}
            @if ($capacity !== [])
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($capacity as $row)
                        <div class="tf-card" wire:key="cap-{{ $row['id'] }}">
                            <div class="tf-head"><span>{{ $row['name'] }}</span><span class="tf-meta">{{ $row['starts_at'] }}–{{ $row['ends_at'] }}</span></div>
                            <div class="text-sm">{{ __('tables.floor.cap_covers', ['covers' => $row['covers'], 'max' => $row['max_covers'] ?? '∞', 'reservations' => $row['reservations']]) }}</div>
                            <div class="tf-meta">{{ __('tables.floor.cap_occupancy', ['percent' => $row['occupancy'], 'seats' => $row['seats']]) }}</div>
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- Plan sale --}}
            @if ($plan)
                @foreach ($plan['areas'] as $area)
                    <section wire:key="area-{{ $area['id'] }}">
                        <h2 class="mb-2 text-base font-semibold">{{ $area['name'] }}</h2>
                        @php($placed = array_values(array_filter($area['tables'], fn ($t) => $t['grid_x'] !== null && $t['grid_y'] !== null)))
                        @php($loose = array_values(array_filter($area['tables'], fn ($t) => $t['grid_x'] === null || $t['grid_y'] === null)))
                        @if ($placed !== [])
                            <div class="tf-map" role="group" aria-label="{{ $area['name'] }}">
                                @foreach ($placed as $table)
                                    <article class="tf-card" style="left: {{ $table['grid_x'] }}%; top: {{ $table['grid_y'] }}%;" data-status="{{ $table['status'] }}" wire:key="map-{{ $table['id'] }}">
                                        <div class="tf-head"><span>{{ $table['label'] }}</span><span class="tf-meta">{{ $table['capacity_min'] }}–{{ $table['capacity_max'] }}</span></div>
                                        <span class="tf-badge" data-tone="{{ $tone[$table['status']] ?? 'gray' }}">{{ __('tables.status.'.$table['status']) }}</span>
                                        @foreach ($table['bookings'] as $booking)
                                            <div class="tf-meta">{{ $booking['time'] }} · {{ __('tables.floor.guests', ['count' => $booking['party']]) }}@if ($booking['name'] !== '') · {{ $booking['name'] }}@endif</div>
                                        @endforeach
                                    </article>
                                @endforeach
                            </div>
                        @endif
                        <div class="tf-grid">
                            @foreach ($loose as $table)
                                <article class="tf-card" data-status="{{ $table['status'] }}" wire:key="tbl-{{ $table['id'] }}">
                                    <div class="tf-head"><span>{{ $table['label'] }}</span><span class="tf-meta">{{ $table['capacity_min'] }}–{{ $table['capacity_max'] }}</span></div>
                                    <span class="tf-badge" data-tone="{{ $tone[$table['status']] ?? 'gray' }}">{{ __('tables.status.'.$table['status']) }}</span>
                                    @foreach ($table['bookings'] as $booking)
                                        <div class="tf-meta">{{ $booking['time'] }} · {{ __('tables.floor.guests', ['count' => $booking['party']]) }}@if ($booking['name'] !== '') · {{ $booking['name'] }}@endif</div>
                                    @endforeach
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endforeach

                @if ($plan['unassigned'] !== [])
                    <section>
                        <h2 class="mb-2 text-base font-semibold">{{ __('tables.floor.unassigned') }}</h2>
                        <p class="mb-2 text-xs text-gray-600">{{ __('tables.floor.unassigned_help') }}</p>
                        <div class="tf-grid">
                            @foreach ($plan['unassigned'] as $booking)
                                <article class="tf-card" wire:key="un-{{ $booking['appointment_id'] }}">
                                    <div class="tf-head"><span>{{ $booking['time'] }}</span><span class="tf-meta">{{ __('tables.floor.guests', ['count' => $booking['party']]) }}</span></div>
                                    @if ($booking['name'] !== '') <div class="tf-meta">{{ $booking['name'] }}</div> @endif
                                    @if ($canUpdate)
                                        <button type="button" class="tf-btn" wire:click="mountAction('move', { appointment: '{{ $booking['appointment_id'] }}' })">{{ __('tables.floor.assign') }}</button>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif
            @endif

            {{-- Dnevna lista --}}
            <section>
                <h2 class="mb-2 text-base font-semibold">{{ __('tables.floor.day_list') }}</h2>
                @if ($list === [])
                    <p class="text-sm text-gray-600">{{ __('tables.floor.no_reservations') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="tf-table">
                            <thead><tr>
                                <th>{{ __('tables.floor.time') }}</th><th>{{ __('tables.floor.party') }}</th><th>{{ __('tables.public.name') }}</th><th>{{ __('tables.floor.table') }}</th><th>{{ __('tables.floor.status') }}</th><th>{{ __('tables.public.notes') }}</th><th></th>
                            </tr></thead>
                            <tbody>
                            @foreach ($list as $row)
                                <tr wire:key="row-{{ $row['appointment_id'] }}">
                                    <td class="tabular-nums">{{ $row['time'] }}</td>
                                    <td>{{ $row['party'] }}</td>
                                    <td>{{ $row['name'] !== '' ? $row['name'] : '—' }}<div class="tf-meta">{{ __('tables.channel.'.$row['channel']) }}</div></td>
                                    <td>{{ $row['tables'] !== '' ? $row['tables'] : '—' }}@if ($row['overbooked']) <div class="tf-meta">{{ __('tables.floor.overbooked') }}</div>@endif</td>
                                    <td>{{ __('tables.appointment_status.'.$row['status']) }}</td>
                                    <td class="max-w-xs">@if ($row['occasion']) <div class="tf-meta">{{ __('tables.occasion.'.$row['occasion']) }}</div>@endif {{ $row['notes'] }}</td>
                                    <td class="whitespace-nowrap">
                                        @if ($canUpdate)
                                            @if ($row['status'] === $requested)
                                                <button type="button" class="tf-btn" wire:click="confirmRequest('{{ $row['appointment_id'] }}')">{{ __('tables.floor.confirm') }}</button>
                                            @endif
                                            @if (in_array($row['status'], ['confirmed', 'requested', 'held'], true))
                                                <button type="button" class="tf-btn" wire:click="arrive('{{ $row['appointment_id'] }}')">{{ __('tables.floor.arrived') }}</button>
                                            @endif
                                            @if (in_array($row['status'], ['confirmed', 'checked_in'], true))
                                                <button type="button" class="tf-btn" wire:click="seat('{{ $row['appointment_id'] }}')">{{ __('tables.floor.seat') }}</button>
                                            @endif
                                            @if (in_array($row['status'], ['checked_in', 'in_progress'], true))
                                                <button type="button" class="tf-btn" wire:click="complete('{{ $row['appointment_id'] }}')">{{ __('tables.floor.complete') }}</button>
                                            @endif
                                            @if (in_array($row['status'], ['confirmed', 'checked_in'], true))
                                                <button type="button" class="tf-btn" wire:click="noShow('{{ $row['appointment_id'] }}')" wire:confirm="{{ __('tables.floor.no_show_confirm') }}">{{ __('tables.floor.no_show') }}</button>
                                            @endif
                                            @if (in_array($row['status'], ['confirmed', 'requested', 'held', 'checked_in', 'in_progress'], true))
                                                <button type="button" class="tf-btn" wire:click="mountAction('move', { appointment: '{{ $row['appointment_id'] }}' })">{{ __('tables.floor.move') }}</button>
                                            @endif
                                            @if (in_array($row['status'], ['confirmed', 'requested', 'held'], true))
                                                <button type="button" class="tf-btn" wire:click="cancelReservation('{{ $row['appointment_id'] }}')" wire:confirm="{{ __('tables.floor.cancel_confirm') }}">{{ __('tables.floor.cancel') }}</button>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-filament-panels::page>
