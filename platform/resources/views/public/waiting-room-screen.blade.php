@php
    use App\Filament\Practice\Support\PracticeLang;
    $columns = ['waiting' => 'orange', 'with_doctor' => 'green', 'expected' => 'blue'];
    $tones = ['orange' => '#ff9f0a', 'green' => '#30d158', 'blue' => '#0a84ff'];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta http-equiv="refresh" content="15">
    <title>{{ PracticeLang::t('practice.waiting_room.tv_title') }}</title>
    <style>
        html, body { margin: 0; height: 100%; background: #000; color: #f7f5f2; font-family: -apple-system, BlinkMacSystemFont, "SF Pro Display", "Inter Variable", "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
        main { box-sizing: border-box; height: 100%; padding: 4vh 4vw; display: flex; flex-direction: column; gap: 3vh; }
        header { display: flex; justify-content: space-between; align-items: baseline; }
        h1 { margin: 0; font-size: 4.2vh; font-weight: 700; letter-spacing: -.02em; }
        .clock { font-size: 4.2vh; font-weight: 600; font-variant-numeric: tabular-nums; color: #a1a1a6; }
        .cols { flex: 1; display: grid; grid-template-columns: repeat(3, 1fr); gap: 2vw; min-height: 0; }
        section { background: #1c1c1e; border-radius: 2.4vh; padding: 2.4vh; display: flex; flex-direction: column; gap: 1.6vh; overflow: hidden; }
        section h2 { margin: 0 0 .8vh; display: flex; align-items: center; gap: 1vh; font-size: 2.6vh; font-weight: 650; color: #a1a1a6; }
        section h2 i { width: 1.4vh; height: 1.4vh; border-radius: 999px; }
        .row { display: flex; justify-content: space-between; align-items: baseline; padding: 1.6vh 2vh; border-radius: 1.6vh; background: #2c2c2e; }
        .row b { font-size: 4.6vh; font-weight: 700; letter-spacing: .02em; }
        .row span { font-size: 3.2vh; font-variant-numeric: tabular-nums; color: #a1a1a6; }
        .empty { color: #6e6e73; font-size: 2.6vh; }
    </style>
</head>
<body>
<main>
    <header>
        <h1>{{ $location->name }}</h1>
        <span class="clock">{{ now($location->timezone)->format('H:i') }}</span>
    </header>
    <div class="cols">
        @foreach ($columns as $key => $tone)
            <section>
                <h2><i style="background: {{ $tones[$tone] }}"></i>{{ PracticeLang::t('practice.waiting_room.'.$key) }}</h2>
                @forelse (array_slice($board[$key], 0, 7) as $card)
                    <div class="row"><b>{{ $card['label'] }}</b><span>{{ $card['time'] }}</span></div>
                @empty
                    <p class="empty">{{ PracticeLang::t('practice.waiting_room.empty_column') }}</p>
                @endforelse
            </section>
        @endforeach
    </div>
</main>
</body>
</html>
