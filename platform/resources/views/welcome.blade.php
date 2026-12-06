<!doctype html>
<html lang="bs">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>TerminiHub — Online rezervacije termina</title>
  <style>
    body{font-family:Inter,system-ui,Arial,sans-serif;background:#0f172a;color:#e2e8f0;margin:0}
    .wrap{max-width:980px;margin:0 auto;padding:56px 24px}
    .card{background:#111827;border:1px solid #1f2937;border-radius:16px;padding:24px;margin-top:20px}
    a{color:#5eead4}
    .btn{display:inline-block;background:#14b8a6;color:#042f2e;padding:12px 16px;border-radius:10px;text-decoration:none;font-weight:700}
    .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-top:24px}
    .pill{display:inline-block;border:1px solid #334155;border-radius:999px;padding:6px 10px;color:#99f6e4;font-size:12px}
  </style>
</head>
<body>
  <div class="wrap">
    <span class="pill">TerminiPlus + Buky parity MVP</span>
    <h1 style="font-size:44px;line-height:1.1;margin:12px 0 16px">Online termini za salone i uslužne biznise.</h1>
    <p style="font-size:18px;color:#cbd5e1;max-width:740px">Klijenti rezervišu sami. Vlasnik upravlja uslugama, zaposlenima, rasporedom i terminima. Napravljeno kao spec-kit Laravel + Filament temelj, spremno za nastavak (podsjetnici, izvještaji, mobile).</p>
    <p style="margin-top:24px;display:flex;gap:12px;flex-wrap:wrap">
      <a class="btn" href="/admin">Uđi u admin panel</a>
      @if($orgs->first())<a class="btn" style="background:#1e293b;color:#e2e8f0" href="/b/{{ $orgs->first()->slug }}">Otvori demo booking</a>@endif
    </p>

    <div class="grid">
      <div class="card"><strong>Online booking</strong><div style="color:#94a3b8;margin-top:6px">Javni link za rezervaciju bez poziva.</div></div>
      <div class="card"><strong>Anti double-booking</strong><div style="color:#94a3b8;margin-top:6px">Slot provjera + DB zaštita za preklapanje.</div></div>
      <div class="card"><strong>Admin panel</strong><div style="color:#94a3b8;margin-top:6px">Usluge, zaposleni, rasporedi, klijenti, termini.</div></div>
      <div class="card"><strong>Spremno za kanale</strong><div style="color:#94a3b8;margin-top:6px">Email/SMS/Telegram/Viber/WhatsApp adapteri.</div></div>
    </div>

    <div class="card">
      <h3 style="margin-top:0">Demo organizacije</h3>
      @forelse($orgs as $org)
        <div style="margin:8px 0"><a href="/b/{{ $org->slug }}">/b/{{ $org->slug }}</a> — {{ $org->name }}</div>
      @empty
        <div>Nema aktivnih organizacija. Pokreni seeder.</div>
      @endforelse
    </div>
  </div>
</body>
</html>
