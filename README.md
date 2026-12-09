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
- ✅ Filament admin (`/admin`) resursi: usluge, zaposleni, klijenti, termini, lokacije, rasporedi, odsustva, lista čekanja
- ✅ Seed demo podataka (`owner@example.com` / `password`, org `demo-salon-glow`)
- ✅ Feature testovi za public booking flow (PHP 8.4)
- ✅ Kopirani/starter adapteri za Telegram/Viber/WhatsApp/SMS (još nisu spojeni na booking flow)

## Brzi start (preporučeno: Docker / PHP 8.4)

> **Važno:** lokalni PHP 8.6 trenutno baca deprecation-e koji u Laravel debug modu mogu završiti kao 500 (`spl_object_hash` / session handler deprecations). Za lokalni run koristite **PHP 8.4** (ili Docker).

### Opcija A — Docker (najlakše)

```bash
cd /Users/zeljkodzafic/Documents/projekti/termini-saas
docker compose up --build
```

App: `http://localhost:8090` (admin: `/admin`, demo booking: `/biznisi/demo-salon-glow/zakazi`)

### Opcija B — Lokalno sa PHP 8.4

```bash
cd /Users/zeljkodzafic/Documents/projekti/termini-saas/platform
cp .env.example .env
# .env.example je već podešen za SQLite quickstart
mkdir -p database && touch database/database.sqlite
/opt/homebrew/opt/php@8.4/bin/php artisan key:generate   # ili php ako je 8.4 default
/opt/homebrew/opt/php@8.4/bin/php artisan migrate --force
/opt/homebrew/opt/php@8.4/bin/php artisan db:seed --force
/opt/homebrew/opt/php@8.4/bin/php artisan serve
```

Ako nemaš PHP 8.4 lokalno:

```bash
brew install php@8.4
```

### Opcija C — Brzi run preko Docker PHP 8.4 (bez compose)

```bash
cd /Users/zeljkodzafic/Documents/projekti/termini-saas/platform
cp .env.example .env
mkdir -p database && touch database/database.sqlite
docker run --rm -it -p 8000:8000 -v "$PWD":/app -w /app php:8.4-cli-alpine sh -lc \
  "apk add --no-cache sqlite-dev oniguruma-dev icu-dev libzip-dev freetype-dev libpng-dev libjpeg-turbo-dev \$PHPIZE_DEPS && docker-php-ext-install pdo_sqlite mbstring intl zip gd bcmath >/dev/null && php artisan key:generate && php artisan migrate --force && php artisan db:seed --force && php artisan serve --host=0.0.0.0 --port=8000"
```

## Demo pristup

- Admin: `http://127.0.0.1:8000/admin`
- Email: `owner@example.com`
- Lozinka: `password`
- Public booking: `http://127.0.0.1:8000/biznisi/demo-salon-glow/zakazi`

## Test

```bash
cd platform
docker run --rm -v "$PWD":/app -w /app php:8.4-cli php artisan test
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

Vidi `.specify/specs/001-core-platform/tasks.md`: onboarding/rasporedi UI polish, status tokovi, email podsjetnici, waitlist flow, izvještaji, widget embed i Flutter app.
