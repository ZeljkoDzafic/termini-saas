{{-- Branded error page (403, 404, 419, 429, 500, 503). Standalone on purpose: no Vite, no Livewire, no database and no
     external requests, so it still renders when the rest of the app is broken. Texts: lang/*/errors.php. --}}
@php
    $brand = (string) config('app.name');
    $palette = ['bg' => '#f6f5f2', 'ink' => '#1d1d4a', 'accent' => '#5b5bd6', 'muted' => '#57534e'];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') — {{ $brand }}</title>
    <link rel="icon" href="{{ url('/icons/icon.svg') }}" type="image/svg+xml">
    <style>
        *,*::before,*::after{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:1.5rem;background:{{ $palette['bg'] }};color:{{ $palette['ink'] }};font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI",Roboto,sans-serif;line-height:1.55}
        main{max-width:34rem;text-align:center}
        .code{font-size:.85rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:{{ $palette['accent'] }}}
        h1{font-size:clamp(2rem,6vw,3rem);line-height:1.1;margin:.5rem 0 1rem;letter-spacing:-.02em}
        p{color:{{ $palette['muted'] }};margin:0 0 2rem;font-size:1.1rem}
        .brand{display:block;margin-bottom:2.5rem;font-weight:700;font-size:1.15rem;color:{{ $palette['ink'] }};text-decoration:none}
        .actions{display:flex;flex-wrap:wrap;gap:.75rem;justify-content:center}
        a.btn{display:inline-flex;align-items:center;min-height:2.9rem;padding:0 1.4rem;border-radius:999px;font-weight:600;text-decoration:none;border:1px solid {{ $palette['ink'] }};color:{{ $palette['ink'] }};background:#fff}
        a.btn.primary{background:{{ $palette['ink'] }};color:#fff}
        a:focus-visible{outline:3px solid {{ $palette['accent'] }};outline-offset:2px}
    </style>
</head>
<body>
<main>
    <a class="brand" href="{{ url('/') }}">{{ $brand }}</a>
    <div class="code">@yield('code')</div>
    <h1>@yield('title')</h1>
    <p>@yield('text')</p>
    <div class="actions">
        <a class="btn primary" href="{{ url('/') }}">{{ __('errors.home') }}</a>
        @hasSection('search')
            <a class="btn" href="{{ url('/biznisi') }}">{{ __('errors.search') }}</a>
        @endif
    </div>
</main>
</body>
</html>
