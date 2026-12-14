<x-filament-panels::page>
    <p>Rotacija besplatnih SMTP provajdera. Namijenjeno transakcionim porukama (kodovi, podsjetnici), ne masovnoj pošti. Strategija: <strong>{{ $summary['strategy'] }}</strong>, okruženje: {{ $summary['environment'] }}, upotrebljivih provajdera: {{ $summary['usable'] }}.</p>

    @if ($summary['usable'] === 0)
        <p role="alert"><strong>Nijedan provajder nije upotrebljiv: poruke se vraćaju u red i ponovo pokušavaju.</strong></p>
    @elseif ($summary['all_near_limit'])
        <p role="alert"><strong>Svi provajderi su blizu limita kvote (&gt; 80%).</strong></p>
    @endif

    <table class="w-full text-sm">
        <thead><tr>
            <th>Provajder</th><th>Stanje</th><th>Ovaj sat</th><th>Danas</th><th>Ovaj mjesec</th><th>Iskorišteno</th><th>Pošiljalac</th><th>Pristup</th><th></th>
        </tr></thead>
        <tbody>
        @foreach ($providers as $p)
            @php($cell = fn ($q) => $q['limit'] === null ? $q['used'].' / -' : $q['used'].' / '.$q['limit'].' (ostalo '.$q['remaining'].')')
            <tr data-provider="{{ $p['name'] }}">
                <td>{{ $p['name'] }}@if ($p['sandbox']) (sandbox)@endif</td>
                <td>{{ $p['state'] }}@if ($p['circuit']['failures'] > 0) ({{ $p['circuit']['failures'] }} grešaka)@endif</td>
                <td>{{ $cell($p['quota']['hour']) }}</td>
                <td>{{ $cell($p['quota']['day']) }}</td>
                <td>{{ $cell($p['quota']['month']) }}</td>
                <td>{{ round($p['usage_ratio'] * 100) }}%@if ($p['near_limit']) !@endif</td>
                <td>{{ $p['from_address'] ?: '-' }}</td>
                <td>{{ $p['host'] }}:{{ $p['port'] }} {{ $p['username'] }} {{ $p['password'] }}</td>
                <td><x-filament::button size="xs" color="gray" wire:click="toggleProvider('{{ $p['name'] }}')">{{ $p['circuit']['manual'] ? 'Uključi' : 'Isključi' }}</x-filament::button></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h3><strong>Zadnjih 30 dana</strong></h3>
    @if ($history === null)
        <p>Statistika nije dostupna (migrirajte tabelu mail_rotation_stats).</p>
    @else
        <p>Poslato: {{ $history['totals']['sent'] }}, greške: {{ $history['totals']['failed'] }}, odbijeno: {{ $history['totals']['rejected'] }}.
            @foreach ($history['by_priority'] as $prio => $c) | {{ $prio }}: {{ $c['sent'] }} / {{ $c['failed'] }} @endforeach
        </p>

        @php($n = count($history['days']))
        <svg viewBox="0 0 {{ $n * 14 }} 90" role="img" aria-label="Poslate poruke po danu (zadnjih 30 dana)" style="width:100%;max-width:640px;height:auto">
            @foreach ($history['days'] as $i => $d)
                @php($hs = (int) round($d['sent'] / $history['max_day'] * 80))
                @php($hf = (int) round($d['failed'] / $history['max_day'] * 80))
                <g data-day="{{ $d['date'] }}">
                    <title>{{ $d['date'] }}: poslato {{ $d['sent'] }}, greške {{ $d['failed'] }}</title>
                    <rect x="{{ $i * 14 + 2 }}" y="{{ 85 - $hs }}" width="10" height="{{ $hs }}" fill="#16a34a" />
                    <rect x="{{ $i * 14 + 2 }}" y="{{ 85 - $hs - $hf }}" width="10" height="{{ $hf }}" fill="#dc2626" />
                </g>
            @endforeach
            <line x1="0" y1="85.5" x2="{{ $n * 14 }}" y2="85.5" stroke="currentColor" stroke-opacity=".3" />
        </svg>
        <p>Zeleno: poslato, crveno: greške (max po danu: {{ $history['max_day'] }}).</p>

        <table class="w-full text-sm">
            <thead><tr><th>Datum</th><th>Poslato</th><th>Greške</th><th>Odbijeno</th>
                @foreach ($history['providers'] as $name)<th>{{ $name }} (ok/greška)</th>@endforeach
            </tr></thead>
            <tbody>
            @foreach (array_reverse($history['days']) as $d)
                <tr data-day="{{ $d['date'] }}"><td>{{ $d['date'] }}</td><td>{{ $d['sent'] }}</td><td>{{ $d['failed'] }}</td><td>{{ $d['rejected'] }}</td>
                    @foreach ($history['providers'] as $name)
                        <td>{{ $d['providers'][$name]['sent'] ?? 0 }} / {{ $d['providers'][$name]['failed'] ?? 0 }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <div><x-filament::button wire:click="sendTest">Pošalji testnu poruku na moju adresu</x-filament::button></div>
</x-filament-panels::page>
