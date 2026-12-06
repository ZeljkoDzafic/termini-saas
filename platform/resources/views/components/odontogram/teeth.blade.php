@props([
    'teeth' => [],
    'dentition' => \App\Enums\Dentition::Permanent,
    'interactive' => false,
    'selected' => null,
])

{{--
    Odontogram v2 (spec 002): anatomski oblik zuba po tipu + dijagram 5 povrsina ispod/iznad
    krune. Ulaz je App\Domain\Clinical\Odontogram\OdontogramVisual::build() (raspored "pogled na
    pacijenta", ogledalno oko sredisnje linije). Cisto prezentaciono; klik salje
    wire:click="selectTooth('NN')" samo kad je $interactive.

    Povrsine: gornja vilica gore = B (bukalno), dolje = L; donja vilica obrnuto. Mezijalna strana
    je uvijek prema sredisnjoj liniji (lijeva polovina slike: desno; desna polovina: lijevo).
--}}

@php
    $maxPosition = $dentition === \App\Enums\Dentition::Permanent ? 8 : 5;
    $cell = 54;
    $midGap = 18;
    $pad = 14;
    $toothH = 96;
    $surf = 30;
    $rowH = 16 + $toothH + 8 + $surf;
    $archGap = 34;
    $width = $pad * 2 + $maxPosition * 2 * $cell + $midGap;
    $height = $pad * 2 + $rowH * 2 + $archGap;
    $colX = fn (int $c): float => $pad + $c * $cell + ($c >= $maxPosition ? $midGap : 0);
    $midX = $colX($maxPosition) - $midGap / 2;

    // Silhueta zuba za GORNJU vilicu u lokalnim koordinatama 40x96 (korijen gore, kruna dolje).
    $roots = [
        'incisor' => 'M15 2 Q20 0 25 2 L27 52 L13 52 Z',
        'canine' => 'M15 0 Q20 -2 25 0 L28 52 L12 52 Z',
        'premolar' => 'M13 4 Q20 0 27 4 L29 52 L11 52 Z',
        'molar' => 'M7 8 Q11 2 15 8 L17 50 L23 50 L25 8 Q29 2 33 8 L36 52 L4 52 Z',
    ];
    $crowns = [
        'incisor' => 'M11 50 L29 50 Q33 62 32 80 Q31 92 20 94 Q9 92 8 80 Q7 62 11 50 Z',
        'canine' => 'M10 50 L30 50 Q35 64 32 80 L20 95 L8 80 Q5 64 10 50 Z',
        'premolar' => 'M9 50 L31 50 Q37 60 36 76 Q35 92 20 93 Q5 92 4 76 Q3 60 9 50 Z',
        'molar' => 'M3 50 L37 50 Q41 60 40 76 Q39 93 28 93 Q24 90 20 93 Q16 90 12 93 Q1 93 0 76 Q-1 60 3 50 Z',
    ];
@endphp

<svg {{ $attributes->class(['w-full h-auto select-none']) }}
     viewBox="0 0 {{ $width }} {{ $height }}" xmlns="http://www.w3.org/2000/svg" role="img"
     aria-label="{{ __('practice.odontogram.aria') }}" data-odontogram-v2 data-dentition="{{ $dentition->value }}">
    <defs>
        <linearGradient id="dh-enamel" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#f1f5f9"/>
        </linearGradient>
        <linearGradient id="dh-gold" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#FDE68A"/><stop offset="1" stop-color="#E9B949"/>
        </linearGradient>
    </defs>

    <line x1="{{ $midX }}" y1="{{ $pad }}" x2="{{ $midX }}" y2="{{ $height - $pad }}" stroke="#CBD5E1" stroke-dasharray="4 5"/>
    <line x1="{{ $pad }}" y1="{{ $pad + $rowH + $archGap / 2 }}" x2="{{ $width - $pad }}" y2="{{ $pad + $rowH + $archGap / 2 }}" stroke="#E2E8F0"/>

    @foreach ($teeth as $tooth)
        @php
            $upper = $tooth['row'] === 0;
            $x = $colX($tooth['column']);
            $baseY = $pad + ($upper ? 0 : $rowH + $archGap);
            $leftHalf = $tooth['column'] < $maxPosition;
            $kind = $tooth['kind'];
            $isSelected = $selected === $tooth['code'];
            $faded = $tooth['missing'];
            // Gornji: broj, zub (korijen gore), povrsine. Donji: povrsine, zub (ogledalno), broj.
            $numberY = $upper ? $baseY + 10 : $baseY + $rowH - 2;
            $toothY = $upper ? $baseY + 16 : $baseY + $surf + 8;
            $surfY = $upper ? $baseY + 16 + $toothH + 8 : $baseY;
            $tx = $x + ($cell - 40) / 2;
            $transform = $upper ? "translate($tx $toothY)" : "translate($tx ".($toothY + $toothH).") scale(1 -1)";
            $sx = $x + ($cell - $surf) / 2;
            $topCode = $upper ? 'B' : 'L';
            $bottomCode = $upper ? 'L' : 'B';
            $leftCode = $leftHalf ? 'D' : 'M';
            $rightCode = $leftHalf ? 'M' : 'D';
            $center = $tooth['surfaces']['O'] ?? $tooth['surfaces']['I'] ?? null;
            $paint = function (?array $mark): string {
                if ($mark === null) return 'fill="#ffffff"';
                return $mark['planned']
                    ? 'fill="'.$mark['color'].'" fill-opacity=".22" stroke="'.$mark['color'].'" stroke-dasharray="2 2"'
                    : 'fill="'.$mark['color'].'"';
            };
        @endphp

        <g data-tooth="{{ $tooth['code'] }}" data-category="{{ $tooth['category'] }}"
           @if ($interactive) wire:click="selectTooth('{{ $tooth['code'] }}')" style="cursor:pointer" @endif
           @class(['dh-tooth'])>
            <title>{{ $tooth['code'] }}@if ($tooth['labels'] !== []) — {{ implode(', ', $tooth['labels']) }}@endif</title>

            <rect x="{{ $x + 2 }}" y="{{ $baseY - 2 }}" width="{{ $cell - 4 }}" height="{{ $rowH + 4 }}" rx="12"
                  fill="{{ $isSelected ? '#DBEAFE' : ($tooth['has_findings'] ? '#F8FAFC' : 'transparent') }}"
                  stroke="{{ $isSelected ? '#3B82F6' : 'transparent' }}" stroke-width="1.5"/>

            <text x="{{ $x + $cell / 2 }}" y="{{ $numberY }}" text-anchor="middle" font-size="11" font-weight="600"
                  fill="{{ $isSelected ? '#1D4ED8' : '#64748B' }}">{{ $tooth['code'] }}</text>

            <g transform="{{ $transform }}" opacity="{{ $faded ? '.28' : '1' }}">
                {{-- Korijen: implantat zamjenjuje korijen navojem --}}
                @if ($tooth['implant'])
                    <g stroke="#475569" stroke-width="2" @if ($tooth['implant']['planned']) stroke-dasharray="3 2" @endif>
                        <path d="M15 8 L25 8 L24 52 L16 52 Z" fill="#CBD5E1"/>
                        @for ($i = 0; $i < 5; $i++)<line x1="13" y1="{{ 14 + $i * 8 }}" x2="27" y2="{{ 11 + $i * 8 }}"/>@endfor
                    </g>
                @else
                    <path d="{{ $roots[$kind] }}" fill="#FEF3C7" fill-opacity=".55" stroke="#CBD5E1" stroke-width="1.5"/>
                @endif
                @if ($tooth['root_canal'])
                    <path d="M20 6 L20 50" stroke="#8B5CF6" stroke-width="3.5" stroke-linecap="round" @if ($tooth['root_canal']['planned']) stroke-dasharray="4 3" @endif/>
                    @if ($kind === 'molar')<path d="M11 10 L15 50 M29 10 L25 50" stroke="#8B5CF6" stroke-width="3" stroke-linecap="round" @if ($tooth['root_canal']['planned']) stroke-dasharray="4 3" @endif/>@endif
                @endif
                {{-- Kruna --}}
                <path d="{{ $crowns[$kind] }}"
                      fill="{{ $tooth['crown'] && ! $tooth['crown']['planned'] ? 'url(#dh-gold)' : 'url(#dh-enamel)' }}"
                      stroke="{{ $tooth['crown'] ? '#B8860B' : '#94A3B8' }}" stroke-width="{{ $tooth['crown'] ? 2.5 : 1.5 }}"
                      @if ($tooth['crown'] && $tooth['crown']['planned']) stroke-dasharray="4 3" @endif/>
                @if ($center && ! $center['planned'])
                    <ellipse cx="20" cy="74" rx="7" ry="6" fill="{{ $center['color'] }}" opacity=".9"/>
                @endif
            </g>

            @if ($tooth['missing'] || $tooth['extraction_planned'])
                <g stroke="#DC2626" stroke-width="3" stroke-linecap="round" @if ($tooth['extraction_planned'] && ! $tooth['missing']) stroke-dasharray="5 4" @endif>
                    <line x1="{{ $x + 10 }}" y1="{{ $toothY + 18 }}" x2="{{ $x + $cell - 10 }}" y2="{{ $toothY + $toothH - 8 }}"/>
                    <line x1="{{ $x + $cell - 10 }}" y1="{{ $toothY + 18 }}" x2="{{ $x + 10 }}" y2="{{ $toothY + $toothH - 8 }}"/>
                </g>
            @endif

            {{-- Dijagram 5 povrsina --}}
            <g transform="translate({{ $sx }} {{ $surfY }})" stroke="#94A3B8" stroke-width="1">
                <polygon points="0,0 30,0 21,9 9,9" {!! $paint($tooth['surfaces'][$topCode] ?? null) !!}><title>{{ $topCode }}</title></polygon>
                <polygon points="0,30 30,30 21,21 9,21" {!! $paint($tooth['surfaces'][$bottomCode] ?? null) !!}><title>{{ $bottomCode }}</title></polygon>
                <polygon points="0,0 9,9 9,21 0,30" {!! $paint($tooth['surfaces'][$leftCode] ?? null) !!}><title>{{ $leftCode }}</title></polygon>
                <polygon points="30,0 21,9 21,21 30,30" {!! $paint($tooth['surfaces'][$rightCode] ?? null) !!}><title>{{ $rightCode }}</title></polygon>
                <rect x="9" y="9" width="12" height="12" {!! $paint($center) !!}><title>O/I</title></rect>
            </g>
        </g>
    @endforeach
</svg>
