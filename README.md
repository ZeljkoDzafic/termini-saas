# NađiTermin (termini-saas)

`termini-saas` (proizvod u aplikaciji: **NađiTermin**, nadjitermin.com) je multi-tenant SaaS za online zakazivanje termina u uslužnim djelatnostima: saloni
i frizeri, barberi, kozmetika, fizioterapija, masaža, treninzi i slične djelatnosti.

Od decembra 2026. projekat je izgrađen na jezgru `dental-saas` (tenancy sa RLS-om, autorizacija,
audit, kalendar sa resursima, direktorijum, notifikacije, naplata) iz kojeg je uklonjen klinički
domen (spec 003). Raniji MVP je sačuvan u grani `legacy/mvp-v1` (ako je kreirana; vidi tasks A01).

Pravila rada za AI agente i ljude su u [AGENTS.md](AGENTS.md).

## Stack

Laravel 12 (PHP 8.4), Filament 4 (paneli `/practice` i `/platform`), PostgreSQL 17 (obavezan: RLS i
exclusion constraint-i, SQLite nije podržan), Redis + Horizon, FrankenPHP/Docker, Blade + Alpine
za javni dio.

## Brzi start (Docker)

Iz korijena repoa:

```bash
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed --class=DemoSeeder
```

- Aplikacija: `http://localhost:8090` (port se mijenja varijablom `HOST_APP_PORT`).
- Panel biznisa: `/practice`, platformski panel: `/platform`, javni direktorij: `/biznisi`,
  demo stranica za zakazivanje: `/biznisi/demo-salon-glow/zakazi`.
- Mailpit (lokalna pošta) je u istom compose-u.
- Aplikacioni env je `platform/.env` (kopija `platform/.env.example`); root `.env` drži samo
  compose interpolaciju (`HOST_*_PORT`).

`DemoSeeder` pravi sintetičke demo biznise (frizerski salon, kozmetički studio, fizioterapija) sa
timom, resursima i uslugama. Lozinka demo naloga se čita iz `DEMO_SEED_PASSWORD`; ako nije
postavljena, generiše se nasumična i ispiše se jednom na kraju seedera. Opcioni
`DemoScheduleSeeder` dodaje demo termine. U produkciji se seederi odbijaju pokrenuti, osim
`DemoSeeder` uz `DEMO_SEED_ALLOW=true`.

## Testovi i kvalitet

Svi alati rade nad PostgreSQL-om (`phpunit.xml`: baza `termini_testing`, korisnik `termini`).

```bash
docker compose exec app vendor/bin/pint --test
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec app php artisan test
```

CI (`.github/workflows/ci.yml`) pokreće Pint, PHPStan, PHPUnit, `composer audit`, frontend build,
provjeru drifta između migracija i `db/schema.sql` i gitleaks.

## Struktura

- `platform/` — Laravel aplikacija (API, Filament paneli, javni web)
- `mobile/` — Flutter klijent (planirano; direktorij još ne postoji)
- `.specify/` — ustav, specifikacije i zadaci (spec 001 jezgro, 002 iskustvo biznisa, 003 NađiTermin v2)
- `docs/` — produkt, operacije, arhitektura (ADR)
- `.github/workflows/` — CI i deploy (Coolify webhook)

## Dokumentacija

- Stanje i zadaci: `.specify/specs/003-termini-na-dental-jezgru/tasks.md`
- Plan do produkcije: `docs/product/PLAN-DO-PRODUKCIJE.md`
- Deployment i release gate: `docs/operations/DEPLOYMENT.md`
- Produkcijski checklist: `docs/operations/PRODUCTION.md`
- Obavještajni kanali: `docs/operations/NOTIFICATIONS.md`
- Rotacija e-pošte (`MAIL_MAILER=rotating`, besplatni SMTP provajderi, kvote, stranica "Pošta"): `docs/MAIL-ROTATION.md`
- Paritet funkcionalnosti sa konkurencijom: `docs/product/FEATURE-PARITY.md`
- Analiza iz 2026-12-06 je ZASTARJELA (vidi napomenu na vrhu dokumenta): `docs/product/ANALIZA-2026-12-06.md`

## Napomene o nasljeđu

Interni nazivi iz `dental-saas` jezgra ostaju u kodu gdje je preimenovanje rizično (npr. uloga
`dentist`, klase `OwnerAsDentistService`, `Clinical` domen, vrijednosti `team_role_dental_*`);
korisnički vidljivi tekstovi su neutralni za uslužne djelatnosti. Plan čišćenja je u `tasks.md`.
