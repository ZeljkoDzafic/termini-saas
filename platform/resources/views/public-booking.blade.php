<!doctype html>
<html lang="bs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $org->name }} — Rezervacija termina</title>
    <style>
        :root{--bg:#f6f8fb;--card:#fff;--ink:#18212b;--muted:#6b7280;--brand:#0f766e;--brand2:#ecfeff;--line:#dbe3ea}
        *{box-sizing:border-box} body{font-family:Inter,system-ui,Arial,sans-serif;background:linear-gradient(180deg,#eef7f6 0,#f6f8fb 220px);margin:0;color:var(--ink)}
        .wrap{max-width:980px;margin:0 auto;padding:24px}
        .card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:20px;box-shadow:0 8px 28px rgba(15,23,42,.05);margin-bottom:16px}
        h1{margin:0 0 8px;font-size:30px} .muted{color:var(--muted)}
        label{display:block;font-size:14px;margin:10px 0 6px;font-weight:600}
        input,select,textarea{width:100%;padding:11px 12px;border:1px solid #cfd8e3;border-radius:10px;font:inherit;background:#fff}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
        .btn{display:inline-block;background:var(--brand);color:#fff;border:0;padding:12px 18px;border-radius:10px;font-weight:700;cursor:pointer}
        .btn:disabled{opacity:.6;cursor:not-allowed}
        .slots{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
        .slot{border:1px solid #99f6e4;background:var(--brand2);padding:9px 12px;border-radius:10px;cursor:pointer}
        .slot input{width:auto;margin-right:6px}
        .ok{background:#ecfdf5;border:1px solid #a7f3d0;padding:12px;border-radius:10px}
        .err{background:#fef2f2;border:1px solid #fecaca;padding:12px;border-radius:10px}
        .top{display:flex;justify-content:space-between;gap:16px;align-items:flex-start}
        .pill{display:inline-block;background:#e6fffb;color:#115e59;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700}
    </style>
</head>
<body>
<div class="wrap">
    <div class="card top">
        <div>
            <div class="pill">Online rezervacija</div>
            <h1>{{ $org->name }}</h1>
            <div class="muted">Izaberite uslugu i termin bez poziva. Potvrdu dobijate odmah.</div>
        </div>
        <div class="muted" style="text-align:right">
            <div><strong>{{ $locations->count() }}</strong> lokacija</div>
            <div><strong>{{ $services->count() }}</strong> usluga</div>
        </div>
    </div>

    <div class="card">
        <h2 style="margin-top:0">1. Izaberi uslugu i termin</h2>
        <form method="GET" action="{{ route('public.booking', $org->slug) }}">
            <div class="grid">
                <div>
                    <label>Lokacija</label>
                    <select name="location_id" required>
                        <option value="">Izaberi lokaciju</option>
                        @foreach($locations as $l)
                            <option value="{{ $l->id }}" @selected(request('location_id')==$l->id)>{{ $l->name }} {{ $l->city ? '('.$l->city.')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Usluga</label>
                    <select name="service_id" required>
                        <option value="">Izaberi uslugu</option>
                        @foreach($services as $s)
                            <option value="{{ $s->id }}" @selected(request('service_id')==$s->id)>{{ $s->name }} ({{ $s->duration_minutes }} min)</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Zaposleni (opcionalno)</label>
                    <select name="staff_profile_id">
                        <option value="">Prvi slobodan</option>
                        @foreach($staff as $st)
                            <option value="{{ $st->id }}" @selected(request('staff_profile_id')==$st->id)>{{ $st->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Datum</label>
                    <input type="date" name="date" min="{{ now()->toDateString() }}" value="{{ request('date', now()->toDateString()) }}" required>
                </div>
            </div>
            <div style="margin-top:14px"><button class="btn" type="submit">Prikaži slobodne termine</button></div>
        </form>

        @if(request()->filled(['service_id','location_id','date']))
            <h3>Slobodni termini</h3>
            <div class="slots">
                @forelse($slots as $slot)
                    <label class="slot">
                        <input type="radio" name="picked_slot" form="bookForm" value="{{ $slot['starts_at'] }}" data-staff="{{ $slot['staff_profile_id'] }}">
                        {{ \Carbon\Carbon::parse($slot['starts_at'])->format('H:i') }}
                    </label>
                @empty
                    <div class="muted">Nema slobodnih termina za izabrani dan. Pokušajte drugi datum ili zaposlenog.</div>
                @endforelse
            </div>
        @endif
    </div>

    <div class="card">
        <h2 style="margin-top:0">2. Potvrdi rezervaciju</h2>
        <div id="msg"></div>
        <form id="bookForm">
            <input type="hidden" name="location_id" value="{{ request('location_id') }}">
            <input type="hidden" name="service_id" value="{{ request('service_id') }}">
            <input type="hidden" name="staff_profile_id" id="staff_profile_id" value="{{ request('staff_profile_id') }}">
            <div class="grid">
                <div><label>Ime</label><input name="first_name" required></div>
                <div><label>Prezime</label><input name="last_name"></div>
                <div><label>Telefon</label><input name="phone" placeholder="+387..."></div>
                <div><label>Email</label><input name="email" type="email"></div>
            </div>
            <label>Napomena</label>
            <textarea name="client_note" rows="3" placeholder="Npr. želim istu frizuru kao prošli put"></textarea>
            <div style="margin-top:14px"><button class="btn" id="submitBtn" type="submit">Rezerviši termin</button></div>
            <p class="muted" style="margin-bottom:0">Potrebno je unijeti telefon ili email.</p>
        </form>
    </div>
</div>
<script>
const form = document.getElementById('bookForm');
const msg = document.getElementById('msg');
const submitBtn = document.getElementById('submitBtn');
const idempotencyKey = (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random());
document.querySelectorAll('input[name="picked_slot"]').forEach(r => r.addEventListener('change', e => {
    document.getElementById('staff_profile_id').value = e.target.dataset.staff || document.getElementById('staff_profile_id').value;
}));
form.addEventListener('submit', async (e) => {
    e.preventDefault();
    msg.innerHTML = '';
    const slot = document.querySelector('input[name="picked_slot"]:checked');
    if (!slot) { msg.innerHTML = '<div class="err">Izaberi slobodan termin.</div>'; return; }
    const fd = new FormData(form);
    const payload = {
        location_id: Number(fd.get('location_id')),
        service_id: Number(fd.get('service_id')),
        staff_profile_id: fd.get('staff_profile_id') ? Number(fd.get('staff_profile_id')) : (slot.dataset.staff ? Number(slot.dataset.staff) : null),
        starts_at: slot.value,
        idempotency_key: idempotencyKey,
        client: { first_name: fd.get('first_name'), last_name: fd.get('last_name'), phone: fd.get('phone'), email: fd.get('email') },
        client_note: fd.get('client_note')
    };
    submitBtn.disabled = true;
    try {
        const res = await fetch('/api/public/{{ $org->slug }}/bookings', {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'}, body: JSON.stringify(payload)});
        const data = await res.json();
        if (!res.ok) {
            const err = data?.errors ? Object.values(data.errors).flat().join(' ') : (data?.message || 'Greška.');
            msg.innerHTML = '<div class="err">'+err+'</div>';
            submitBtn.disabled = false;
            return;
        }
        msg.innerHTML = '<div class="ok">'+(data.message || 'Rezervisano.')+' Vrijeme: '+new Date(data.booking.starts_at).toLocaleString()+'</div>';
        form.reset();
    } catch (err) {
        msg.innerHTML = '<div class="err">Greška pri slanju. Pokušajte ponovo.</div>';
        submitBtn.disabled = false;
    }
});
</script>
</body>
</html>
