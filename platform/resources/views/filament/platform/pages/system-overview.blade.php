@php
    $t = fn (string $key): string => \App\Filament\Practice\Support\PracticeLang::t('platform.'.$key);
    $orgs = $growth['organizations'];
    $num = fn (int $n): string => number_format($n, 0, ',', '.');
@endphp

<x-filament-panels::page>
    <style>
        .dh-sys-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); }
        .dh-sys-tile { border-radius: 1rem; background: var(--dh-surface, #fff); padding: 1rem 1.25rem; box-shadow: 0 0 0 1px rgb(0 0 0 / .06); }
        .dark .dh-sys-tile { background: rgb(255 255 255 / .04); box-shadow: 0 0 0 1px rgb(255 255 255 / .08); }
        .dh-sys-label { font-size: .8125rem; color: rgb(100 100 110); }
        .dark .dh-sys-label { color: rgb(170 170 180); }
        .dh-sys-value { margin-top: .25rem; font-size: 1.75rem; font-weight: 600; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
        .dh-sys-dot { display: inline-block; width: .5rem; height: .5rem; border-radius: 999px; margin-right: .5rem; vertical-align: middle; }
        .dh-sys-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .dh-sys-table th { text-align: left; font-weight: 500; font-size: .75rem; color: rgb(100 100 110); padding: .5rem .75rem; border-bottom: 1px solid rgb(0 0 0 / .06); }
        .dh-sys-table td { padding: .625rem .75rem; border-bottom: 1px solid rgb(0 0 0 / .04); font-variant-numeric: tabular-nums; }
        .dark .dh-sys-table th, .dark .dh-sys-table td { border-color: rgb(255 255 255 / .06); }
        .dh-sys-table td.num, .dh-sys-table th.num { text-align: right; }
        .dh-sys-pill { display: inline-flex; align-items: center; border-radius: 999px; padding: .125rem .625rem; font-size: .75rem; font-weight: 500; }
        .dh-sys-pill.ok { background: rgb(22 163 74 / .12); color: rgb(21 128 61); }
        .dh-sys-pill.off { background: rgb(120 120 130 / .12); color: rgb(82 82 91); }
        .dh-sys-pill.bad { background: rgb(220 38 38 / .12); color: rgb(185 28 28); }
        .dark .dh-sys-pill.ok { color: rgb(134 239 172); } .dark .dh-sys-pill.off { color: rgb(212 212 216); } .dark .dh-sys-pill.bad { color: rgb(252 165 165); }
    </style>

    {{-- Zdravlje servisa --}}
    <x-filament::section :heading="$t('zdravlje')">
        <div class="dh-sys-grid">
            @foreach ($health as $check)
                <div class="dh-sys-tile" data-health="{{ $check['key'] }}">
                    <div class="dh-sys-label">{{ $t('h_'.$check['key']) }}</div>
                    <div class="mt-2 flex items-center justify-between gap-2">
                        <span class="dh-sys-pill {{ $check['ok'] ? 'ok' : 'bad' }}">
                            <span class="dh-sys-dot" style="background: currentColor"></span>{{ $check['ok'] ? $t('radi') : $t('problem') }}
                        </span>
                        <span class="text-sm tabular-nums text-gray-500">{{ $check['detail'] }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    {{-- Platforma --}}
    <x-filament::section :heading="$t('platforma')">
        <div class="dh-sys-grid">
            <div class="dh-sys-tile"><div class="dh-sys-label">{{ $t('ordinacije_aktivne') }}</div><div class="dh-sys-value">{{ $num($orgs['active'] ?? 0) }}</div></div>
            <div class="dh-sys-tile"><div class="dh-sys-label">{{ $t('ordinacije_na_cekanju') }}</div><div class="dh-sys-value">{{ $num($orgs['pending'] ?? 0) }}</div></div>
            <div class="dh-sys-tile"><div class="dh-sys-label">{{ $t('registracije_otvorene') }}</div><div class="dh-sys-value">{{ $num($growth['signups_open']) }}</div></div>
            <div class="dh-sys-tile">
                <div class="dh-sys-label">{{ $t('korisnici') }}</div>
                <div class="dh-sys-value">{{ $num($growth['users_total']) }}</div>
                <div class="dh-sys-label">+{{ $num($growth['users_new_7d']) }} {{ $t('korisnici_novi') }}</div>
            </div>
            <div class="dh-sys-tile"><div class="dh-sys-label">{{ $t('pacijenti_sa_nalogom') }}</div><div class="dh-sys-value">{{ $num($growth['patients_with_login']) }}</div></div>
            <div class="dh-sys-tile"><div class="dh-sys-label">{{ $t('mrr') }}</div><div class="dh-sys-value">{{ $num($growth['mrr_bam']) }} <span class="text-base font-medium text-gray-500">KM</span></div></div>
        </div>

        <div class="mt-6">
            <h3 class="mb-2 text-sm font-semibold">{{ $t('pretplate') }}</h3>
            @if ($growth['subscriptions'] === [])
                <p class="text-sm text-gray-500">{{ $t('nema_pretplata') }}</p>
            @else
                <table class="dh-sys-table">
                    <thead><tr><th>{{ $t('paket') }}</th>@foreach (['trialing', 'active', 'past_due', 'cancelled'] as $s)<th class="num">{{ $t('s_'.$s) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($growth['subscriptions'] as $plan => $byStatus)
                            <tr><td class="font-medium">{{ $plan }}</td>@foreach (['trialing', 'active', 'past_due', 'cancelled'] as $s)<td class="num">{{ $byStatus[$s] ?? 0 }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </x-filament::section>

    {{-- Kanali + isporuka --}}
    <x-filament::section :heading="$t('kanali')" :description="$t('telegram_hint')">
        <table class="dh-sys-table">
            <thead>
                <tr>
                    <th>{{ $t('kanal') }}</th><th>{{ $t('status') }}</th>
                    <th class="num">{{ $t('isporuceno') }}</th><th class="num">{{ $t('poslato') }}</th><th class="num">{{ $t('neuspjelo') }}</th><th class="num">{{ $t('u_redu') }}</th>
                    <th class="num">{{ $t('isporuka_7d') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($channels as $row)
                    @php($d = $day[$row['channel']] ?? ['delivered' => 0, 'sent' => 0, 'failed' => 0, 'queued' => 0, 'total' => 0])
                    <tr data-channel="{{ $row['channel'] }}">
                        <td class="font-medium">{{ $t('ch_'.$row['channel']) }}</td>
                        <td>
                            @if ($row['enabled'] && $row['configured'])
                                <span class="dh-sys-pill ok">{{ $t('ukljucen') }}</span>
                            @elseif ($row['enabled'])
                                <span class="dh-sys-pill bad">{{ $t('nije_podesen') }}</span>
                            @else
                                <span class="dh-sys-pill off">{{ $t('iskljucen') }}</span>
                                @if ($row['configured'])<span class="ml-1 text-xs text-gray-500">{{ $t('podesen') }}</span>@endif
                            @endif
                        </td>
                        <td class="num">{{ $d['delivered'] }}</td>
                        <td class="num">{{ $d['sent'] }}</td>
                        <td class="num {{ $d['failed'] > 0 ? 'text-danger-600 font-semibold' : '' }}">{{ $d['failed'] }}</td>
                        <td class="num">{{ $d['queued'] }}</td>
                        <td class="num text-gray-500">{{ $week[$row['channel']]['total'] ?? 0 }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="mt-2 text-xs text-gray-500">{{ $t('isporuka_24h') }}</p>
    </x-filament::section>

    <x-filament::section :heading="$t('greske')">
        @if ($failures === [])
            <p class="text-sm text-gray-500">{{ $t('nema_gresaka') }}</p>
        @else
            <table class="dh-sys-table">
                <thead><tr><th>{{ $t('vrijeme') }}</th><th>{{ $t('ordinacija') }}</th><th>{{ $t('kanal') }}</th><th>{{ $t('sablon') }}</th><th>{{ $t('greska') }}</th></tr></thead>
                <tbody>
                    @foreach ($failures as $f)
                        <tr>
                            <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($f['at'])->timezone(config('app.display_timezone', 'UTC'))->format('d.m. H:i') }}</td>
                            <td>{{ $f['organization'] }}</td>
                            <td>{{ $t('ch_'.$f['channel']) }}</td>
                            <td class="font-mono text-xs">{{ $f['template'] }}</td>
                            <td class="text-xs text-gray-600">{{ $f['error'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-panels::page>
