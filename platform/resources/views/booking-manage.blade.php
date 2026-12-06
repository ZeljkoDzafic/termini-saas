<!doctype html>
<html lang="bs">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Upravljanje terminom — {{ $booking->organization?->name }}</title>
  <style>
    body{font-family:Inter,system-ui,Arial,sans-serif;background:#f6f8fb;margin:0;color:#18212b}
    .wrap{max-width:760px;margin:0 auto;padding:24px}
    .card{background:#fff;border:1px solid #dbe3ea;border-radius:16px;padding:22px;box-shadow:0 8px 28px rgba(15,23,42,.05)}
    .muted{color:#6b7280} .row{padding:10px 0;border-bottom:1px solid #eef2f7;display:flex;justify-content:space-between;gap:16px}
    .btn{display:inline-block;background:#dc2626;color:#fff;border:0;padding:12px 16px;border-radius:10px;font-weight:700;cursor:pointer}
    .ok{background:#ecfdf5;border:1px solid #a7f3d0;padding:12px;border-radius:10px;margin-bottom:12px}
    .err{background:#fef2f2;border:1px solid #fecaca;padding:12px;border-radius:10px;margin-bottom:12px}
  </style>
</head>
<body>
  <div class="wrap">
    <div class="card">
      <h1 style="margin-top:0">Vaš termin</h1>
      @if(session('ok'))<div class="ok">{{ session('ok') }}</div>@endif
      @if(session('err'))<div class="err">{{ session('err') }}</div>@endif
      <div class="row"><span class="muted">Biznis</span><strong>{{ $booking->organization?->name }}</strong></div>
      <div class="row"><span class="muted">Usluga</span><strong>{{ $booking->service?->name }}</strong></div>
      <div class="row"><span class="muted">Zaposleni</span><strong>{{ $booking->staffProfile?->display_name ?? 'Bilo koji' }}</strong></div>
      <div class="row"><span class="muted">Vrijeme</span><strong>{{ optional($booking->starts_at)->format('d.m.Y H:i') }}</strong></div>
      <div class="row"><span class="muted">Status</span><strong>{{ $booking->status }}</strong></div>

      @if(in_array($booking->status, ['requested','confirmed']) && $booking->starts_at?->isFuture())
        <form method="POST" action="{{ URL::signedRoute('public.booking.cancel', ['booking' => $booking->id]) }}" style="margin-top:18px" onsubmit="return confirm('Sigurno želite otkazati termin?')">
          @csrf
          <label style="display:block;font-size:14px;margin-bottom:6px">Razlog otkazivanja (opcionalno)</label>
          <input name="reason" style="width:100%;padding:10px;border:1px solid #cfd8e3;border-radius:10px;margin-bottom:12px" maxlength="255">
          <button class="btn" type="submit">Otkaži termin</button>
        </form>
      @else
        <p class="muted" style="margin-top:18px">Ovaj termin se više ne može otkazati online.</p>
      @endif
    </div>
  </div>
</body>
</html>
