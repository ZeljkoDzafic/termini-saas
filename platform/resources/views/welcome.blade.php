<!doctype html>
<html lang="bs">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>TerminiHub</title>
  <style>
    body{font-family:Inter,system-ui,Arial,sans-serif;background:#0f172a;color:#e2e8f0;margin:0}
    .wrap{max-width:900px;margin:0 auto;padding:56px 24px}
    .card{background:#111827;border:1px solid #1f2937;border-radius:16px;padding:24px;margin-top:20px}
    a{color:#5eead4}
    .btn{display:inline-block;background:#14b8a6;color:#042f2e;padding:12px 16px;border-radius:10px;text-decoration:none;font-weight:700}
  </style>
</head>
<body>
  <div class="wrap">
    <p style="color:#5eead4;font-weight:700">TerminiHub</p>
    <h1 style="font-size:42px;line-height:1.1;margin:8px 0 16px">Online termini za salone i uslužne biznise.</h1>
    <p style="font-size:18px;color:#cbd5e1;max-width:700px">Klijenti rezervišu sami. Vi upravljate rasporedom, osobljem, uslugama i podsjetnicima na jednom mjestu.</p>
    <p style="margin-top:24px">
      <a class="btn" href="/admin">Uđi u admin panel</a>
    </p>
    <div class="card">
      <h3 style="margin-top:0">Demo javni booking</h3>
      @forelse($orgs as $org)
        <div><a href="/b/{{ $org->slug }}">/b/{{ $org->slug }}</a> — {{ $org->name }}</div>
      @empty
        <div>Nema aktivnih organizacija. Pokreni seeder.</div>
      @endforelse
    </div>
  </div>
</body>
</html>
