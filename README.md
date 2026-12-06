# Termini SaaS

`termini-saas` je spec-kit projekt za online rezervacije termina za uslužne biznise (saloni, barberi, beauty, wellness i sl.).

Inspiracija/paritet funkcionalnosti: **TerminPlus** + **Buky**.  
Tehnički obrasci (monorepo, CI/CD, docker, notifikacijski adapteri): **dental-saas**.

## Šta je trenutno implementirano (MVP skeleton)

- ✅ Spec-kit dokumenti (`.specify/memory/constitution.md`, `spec/plan/data-model/tasks/quickstart`)
- ✅ Laravel 12 + Filament 4 bootstrap u `platform/`
- ✅ Core model/migracija: organizations, locations, services, staff, clients, bookings, booking_events, notification_logs
- ✅ DB zaštita od duplog termina (Postgres exclusion constraint za staff + preklapanje)
- ✅ `BookingService` (slotovi + transakcijska kreacija termina)
- ✅ Public API: `GET /api/public/{slug}`, `GET /api/public/{slug}/slots`, `POST /api/public/{slug}/bookings`
- ✅ Javni booking page: `/b/{slug}`
- ✅ Filament admin (`/admin`) resursi: usluge, zaposleni, klijenti, termini
- ✅ Seed demo podataka (`owner@example.com` / `password`, org `salon-demo`)
- ✅ Feature test za public booking API (prolazi u Docker PHP 8.4)
- ✅ Kopirani/starter adapteri za Telegram/Viber/WhatsApp/SMS (još nisu spojeni na booking flow)

## Brzi start (lokalno, bez Docker app containera)

> Napomena: na lokalnoj mašini je PHP 8.6 i neki Laravel/Symfony dependencyi trenutno bacaju deprecation kroz `spl_object_hash()`; za stabilan test koristite PHP 8.4 (npr. Docker).

```bash
cd platform
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
# u .env postavi DB_CONNECTION=sqlite i ukloni PG varijable po potrebi
php artisan migrate --force
php artisan db:seed --force
php artisan serve
```

Otvori:
- Landing: `http://127.0.0.1:8000/`
- Public booking: `http://127.0.0.1:8000/b/salon-demo`
- Admin: `http://127.0.0.1:8000/admin` (owner@example.com / password)

## Test (preporučeno PHP 8.4)

```bash
cd platform
docker run --rm -v "$PWD":/app -w /app php:8.4-cli php artisan test --filter=PublicBookingApiTest
```

## Paritet (sažetak)

### TerminPlus/Buky must-have
- online self-service booking (usluga/termin/zaposleni)
- ručna rezervacija u adminu
- raspored zaposlenih + radno vrijeme + pauze/odsustva
- sprječavanje duplih termina
- podsjetnici (email/SMS; kanali adapter-ready)
- više zaposlenih/lokacija
- izvještaji, lista čekanja, pravila otkazivanja (sljedeće faze)

Detalji: `docs/product/FEATURE-PARITY.md` i `.specify/specs/001-core-platform/*`.

## Struktura

- `platform/` — Laravel 12 API + Filament admin + public web
- `mobile/` — Flutter (planirano)
- `.specify/` — constitution/spec/plan/tasks
- `docs/` — product/operations bilješke
- `.github/workflows/` — CI/deploy (adaptirano iz dental-saas)

## Sljedeći koraci

Vidi `.specify/specs/001-core-platform/tasks.md` (Faza 1+): kompletirati onboarding/rasporede UI, status tokove, email podsjetnike, waitlist, izvještaje, widget embed i Flutter app.
