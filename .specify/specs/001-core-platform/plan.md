# Plan implementacije — Termini SaaS Core Platform

## 1. Arhitektura

Monorepo (isti obrazac kao dental-saas):

- `platform/` — Laravel 12 (PHP 8.4) modularni monolit + Filament 4 admin paneli.
- `mobile/` — Flutter aplikacija (klijent + opcionalno owner mode kasnije).
- root — `.specify` specifikacije, docs, docker compose, CI/CD.

### Backend moduli (`platform/app/Domain/*`)

- `Identity` — korisnici, autentikacija, OTP/magic link za klijente.
- `Tenancy` — organizacije, lokacije, članstva, role/permissions.
- `Catalog` — usluge, kategorije, trajanja, cijene, dodaci.
- `Staff` — osoblje, kompetencije, rasporedi, odsustva.
- `Scheduling` — dostupnost, slot engine, booking, promjene statusa, waitlist.
- `Clients` — klijentski profili u tenant kontekstu, historija, napomene.
- `Notifications` — email/SMS/Telegram/Viber/WhatsApp adapteri, podsjetnici, opt-in.
- `Billing` — evidencija naplate, izvještaji (bez fiskalizacije u MVP).
- `Public` — javni profil, direktorijum, booking API.

### Frontend površine

- Filament **Practice/Business panel** (`/app`) — vlasnik/osoblje.
- Filament **Platform panel** (`/platform`) — super admin.
- Javni web (Blade/Alpine) — direktorijum + booking + landing.
- Flutter app — klijentsko iskustvo (pretraga, rezervacija, termini, podsjetnici).

## 2. Tehnološke odluke

- PostgreSQL 17: izvor istine; `btree_gist` + exclusion constraint za no-double-booking.
- Redis: queue/cache/rate limit.
- S3/MinIO: fajlovi (logo, slike usluga).
- Queue (Horizon): podsjetnici, notifikacije, webhooks.
- API-first: public/portal/mobile koriste iste JSON ugovore.
- CI: Pint + Larastan + PHPUnit + Vite build + schema drift + gitleaks (kopirano/adaptirano iz dental-saas).

## 3. Ključni domeni i pravila

### Booking engine

Ulaz: `organization`, `location`, `service`, `staff` (ili any), `date range`.

Slot je validan ako su zadovoljeni svi uslovi:
- unutar radnog vremena lokacije;
- unutar radnog vremena osoblja;
- osoblje može izvesti uslugu;
- nema konfliktnog termina (statusi koji zauzimaju kapacitet);
- nema odsustva/pauze;
- poštovan buffer prije/poslije;
- poštovana pravila najranijeg/najkasnijeg bookinga.

Potvrda:
- `SELECT ... FOR UPDATE` / serijalizabilna transakcija na relevantnom resursu.
- DB exclusion constraint nad `staff_id + tstzrange(slot)` kao zadnja zaštita.
- idempotency key za klijentski retry.

### Status model termina

`requested -> confirmed -> completed`
            `-> cancelled`
            `-> no_show`
`confirmed -> cancelled/rescheduled`

Pravila:
- klijent može otkazati samo po policy-ju (npr. X sati prije);
- vlasnik/osoblje može ručno upravljati;
- svaka promjena upisuje audit event.

## 4. Faze

### Faza 0 — Foundation (P0)
- Laravel skeleton u `platform/`, auth, tenancy, roles.
- Docker dev okruženje, CI zelen.
- Bazni modeli: Organization, Location, User, Membership.

### Faza 1 — Core booking (P0)
- Services, Staff, Schedules, TimeOff.
- Booking engine + DB zaštita.
- Business panel kalendar/lista termina.
- Public booking API + osnovni web flow.

### Faza 2 — Client experience (P0/P1)
- Klijentski profil/historija.
- Podsjetnici (email + adapteri Telegram/Viber/WhatsApp/SMS).
- Otkaži/pomjeri po pravilima.

### Faza 3 — Public presence (P1)
- Javni profil biznisa, direktorijum, SEO osnovice.
- Lista čekanja.

### Faza 4 — Reports & admin (P1)
- Izvještaji prihoda/termina/osoblja/usluga.
- Platform admin, planovi/limiti.

### Faza 5 — Flutter mobile (P1)
- API auth, listing, booking, my appointments, push.

## 5. Sigurnost

- Policy + tenant scope na svakom upitu.
- Audit log append-only za kritične događaje.
- Rate limit na javnim booking endpointima.
- Signed URLs za fajlove.
- Tajne samo kroz env/secrets.

## 6. Observability

- Structured logs bez PII/tokena.
- Health endpoint `/up`.
- Queue/horizon monitoring.
- Audit log odvojen od app loga.

## 7. Definition of Done (po feature-u)

- Spec ažuriran.
- Migracija + model + policy + test.
- Tenant isolation test.
- Audit događaj.
- Pint/PHPStan/test prolaze.
