@props([
    'entries' => [],
    'dentition' => \App\Enums\Dentition::Permanent,
])

{{--
    T205 — SVG odontogram (ADR-0004: 2D SVG chart prije 3D-a). Anonimna Blade komponenta, cisto
    prezentaciona: prima gotovu listu App\Domain\Clinical\Odontogram\ToothChartEntry (vidi
    OdontogramChartViewModel) i za svaki zub crta jedan <rect> (data-density chart, ne
    anatomska ilustracija zuba) sa FDI kodom kao labelom.

    Raspored (univerzalna FDI konvencija, "pogled na pacijenta"): gornji red gore-desno |
    gore-lijevo, donji red dolje-desno | dolje-lijevo, ogledalno oko sredisnje linije — kolona
    i red za svaki zub su vec izracunati u OdontogramChartViewModel::gridPosition(), ova
    komponenta samo mnozi kolonu/red sa velicinom celije da dobije SVG koordinate.

    `<title>` po zubu (ARIA/accessibility, ADR-0004 "SVG je nativno pristupacan") i
    `data-tooth`/`data-category` atributi (testabilnost — tests/Feature/Filament
    /PracticeViewOdontogramPageTest.php provjerava tacan broj i kategoriju celija bez parsiranja
    vizuelnog izgleda).
--}}

@php
    $maxPosition = $dentition === \App\Enums\Dentition::Permanent ? 8 : 5;
    $cellSize = 44;
    $cellGap = 4;
    $midlineGap = 14;
    $archGap = 30;
    $padding = 12;

    $columns = $maxPosition * 2;
    $width = $padding * 2 + $columns * $cellSize + $midlineGap;
    $height = $padding * 2 + 2 * $cellSize + $archGap;

    $columnX = static fn (int $column): float => $padding + $column * $cellSize + ($column >= $maxPosition ? $midlineGap : 0);
    $rowY = static fn (int $row): float => $padding + $row * ($cellSize + $archGap);

    $midlineX = $columnX($maxPosition) - ($midlineGap / 2);
@endphp

<svg
    {{ $attributes->class(['w-full h-auto']) }}
    viewBox="0 0 {{ $width }} {{ $height }}"
    xmlns="http://www.w3.org/2000/svg"
    role="img"
    aria-label="Odontogram — karta zuba po FDI numeraciji"
    data-odontogram-chart
    data-dentition="{{ $dentition->value }}"
>
    <line
        x1="{{ $midlineX }}"
        y1="0"
        x2="{{ $midlineX }}"
        y2="{{ $height }}"
        stroke="#D1D5DB"
        stroke-width="1"
        stroke-dasharray="4 4"
    />

    @foreach ($entries as $entry)
        @php
            $x = $columnX($entry->column);
            $y = $rowY($entry->row);
            $category = $entry->category;
            $size = $cellSize - $cellGap;
        @endphp

        <g data-tooth="{{ $entry->fdiCode }}" data-category="{{ $category->value }}">
            <rect
                x="{{ $x }}"
                y="{{ $y }}"
                width="{{ $size }}"
                height="{{ $size }}"
                rx="6"
                fill="{{ $category->fillColor() }}"
                stroke="{{ $category->strokeColor() }}"
                stroke-width="2"
                @if ($category->isDashed()) stroke-dasharray="4 3" @endif
            ><title>{{ $entry->fdiCode }} — {{ $category->label() }}</title></rect>
            <text
                x="{{ $x + $size / 2 }}"
                y="{{ $y + $size / 2 }}"
                text-anchor="middle"
                dominant-baseline="central"
                font-size="12"
                fill="#111827"
            >{{ $entry->fdiCode }}</text>
        </g>
    @endforeach
</svg>
