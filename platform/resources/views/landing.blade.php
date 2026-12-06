<!doctype html>
<html lang="bs">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>TerminiHub — softver za online zakazivanje</title>
  <meta name="description" content="TerminiHub: online zakazivanje termina za salone, barbere i uslužne biznise. Link za rezervaciju, raspored zaposlenih, podsjetnici i admin panel.">
  <style>
    :root{--bg:#0b1220;--card:#121b2e;--line:#22314f;--text:#e8eefc;--muted:#a9b7d0;--brand:#26c6a2;--brand2:#7ee7cf}
    *{box-sizing:border-box} body{margin:0;font-family:Inter,system-ui,Arial,sans-serif;background:radial-gradient(1000px 500px at 10% -10%,#1a3a52,transparent),var(--bg);color:var(--text)}
    .wrap{max-width:1100px;margin:0 auto;padding:28px 20px 60px}
    .nav{display:flex;justify-content:space-between;align-items:center;gap:16px}
    .logo{font-weight:800;font-size:22px;letter-spacing:.3px}.logo span{color:var(--brand)}
    .btn{display:inline-block;padding:12px 18px;border-radius:10px;text-decoration:none;font-weight:700}
    .btn-primary{background:var(--brand);color:#06261d}.btn-ghost{border:1px solid #35507a;color:var(--text)}
    .hero{display:grid;grid-template-columns:1.2fr .8fr;gap:28px;align-items:center;padding:52px 0}
    h1{font-size:52px;line-height:1.05;margin:0 0 16px} .lead{font-size:20px;color:var(--muted);max-width:720px}
    .card{background:rgba(18,27,46,.9);border:1px solid var(--line);border-radius:18px;padding:22px}
    .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:18px}
    .kpi{font-size:14px;color:var(--muted)} .kpi strong{display:block;color:var(--text);font-size:20px;margin-bottom:4px}
    .section{padding:24px 0} h2{font-size:32px;margin:0 0 10px} .muted{color:var(--muted)}
    .feature{padding:18px;border:1px solid var(--line);border-radius:14px;background:#10182a}
    .price{font-size:34px;font-weight:800;margin:10px 0} ul{padding-left:18px;color:var(--muted)}
    .badge{display:inline-block;background:#123a34;color:#8ff0d8;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700}
    .footer{margin-top:36px;padding-top:20px;border-top:1px solid var(--line);color:var(--muted);font-size:14px}
    @media(max-width:900px){.hero{grid-template-columns:1fr} h1{font-size:40px}.grid{grid-template-columns:1fr}}
  </style>
</head>
<body>
  <div class="wrap">
    <div class="nav">
      <div class="logo">Termini<span>Hub</span></div>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a class="btn btn-ghost" href="/admin">Prijava za biznise</a>
        @if($orgs->first())<a class="btn btn-primary" href="/b/{{ $orgs->first()->slug }}">Isprobaj demo rezervaciju</a>@endif
      </div>
    </div>

    <div class="hero">
      <div>
        <div class="badge">Napravljen po uzoru na TerminPlus + Buky</div>
        <h1>Manje poziva.<br>Više popunjenih termina.</h1>
        <p class="lead">TerminiHub je online sistem za zakazivanje za salone, barbere, kozmetičare i uslužne biznise. Klijenti biraju uslugu i termin sami — vi imate punu kontrolu nad rasporedom.</p>
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:20px">
          @if($orgs->first())<a class="btn btn-primary" href="/b/{{ $orgs->first()->slug }}">Otvori javnu rezervaciju</a>@endif
          <a class="btn btn-ghost" href="#funkcije">Pogledaj funkcije</a>
        </div>
        <p class="muted" style="margin-top:14px">Podržano: online booking • ručni termini • rasporedi • lista čekanja • email potvrde/podsjetnici • API</p>
      </div>
      <div class="card">
        <div class="kpi"><strong>24/7 online rezervacije</strong>Klijenti zakazuju i van radnog vremena.</div>
        <hr style="border:0;border-top:1px solid var(--line);margin:16px 0">
        <div class="kpi"><strong>Bez duplih termina</strong>Slot engine + DB zaštita od preklapanja.</div>
        <hr style="border:0;border-top:1px solid var(--line);margin:16px 0">
        <div class="kpi"><strong>Za tim i više lokacija</strong>Zaposleni, rasporedi, odsustva, usluge.</div>
      </div>
    </div>

    <div class="section" id="funkcije">
      <h2>Sve što treba za zakazivanje</h2>
      <p class="muted">MVP spreman za pilot i dalje produkcijsko hardeniranje.</p>
      <div class="grid">
        <div class="feature"><strong>Online booking link</strong><p class="muted">Javni profil `/b/{slug}` gdje klijent bira uslugu, zaposlenog i termin.</p></div>
        <div class="feature"><strong>Admin panel</strong><p class="muted">Filament panel za usluge, zaposlene, rasporede, klijente i termine.</p></div>
        <div class="feature"><strong>Rasporedi i odsustva</strong><p class="muted">Radno vrijeme, pauze/odsustva i realna dostupnost.</p></div>
        <div class="feature"><strong>Ručno zakazivanje</strong><p class="muted">Vlasnik može dodati termin telefonom ili uživo.</p></div>
        <div class="feature"><strong>Lista čekanja</strong><p class="muted">Upis klijenata kada nema slobodnih termina.</p></div>
        <div class="feature"><strong>Podsjetnici</strong><p class="muted">Email potvrde/podsjetnici + adapteri za SMS/Telegram/Viber/WhatsApp (spremni za povezivanje).</p></div>
      </div>
    </div>

    <div class="section">
      <h2>Jednostavne cijene (prijedlog)</h2>
      <div class="grid">
        <div class="card"><strong>Start</strong><div class="price">49 KM</div><ul><li>1 lokacija</li><li>do 3 zaposlena</li><li>online booking</li><li>email podsjetnici</li></ul></div>
        <div class="card" style="border-color:#2f8f7a"><strong>Rast</strong><div class="price">89 KM</div><ul><li>više zaposlenih</li><li>lista čekanja</li><li>SMS/WA kanali</li><li>izvještaji</li></ul></div>
        <div class="card"><strong>Pro</strong><div class="price">149 KM</div><ul><li>više lokacija</li><li>napredni izvještaji</li><li>API/widget</li><li>prioritetna podrška</li></ul></div>
      </div>
    </div>

    <div class="section">
      <h2>Demo biznisi</h2>
      <div class="card">
        @forelse($orgs as $org)
          <div style="display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--line)">
            <div><strong>{{ $org->name }}</strong><div class="muted">/b/{{ $org->slug }}</div></div>
            <a class="btn btn-ghost" href="/b/{{ $org->slug }}">Rezerviši termin</a>
          </div>
        @empty
          <div class="muted">Nema demo organizacije. Pokrenite seeder.</div>
        @endforelse
      </div>
    </div>

    <div class="footer">
      <div>TerminiHub • Laravel + Filament + API-first • Spec-kit vođen razvoj.</div>
    </div>
  </div>
</body>
</html>
