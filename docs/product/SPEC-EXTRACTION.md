# Spec extraction — Termini SaaS

Ovaj dokument bilježi šta je preuzeto iz `dental-saas` (tehnički/operativni obrasci) i šta je preuzeto kao funkcionalna inspiracija iz `terminplus.net` i `buky.me`.

## 1) Iz dental-saas (preuzeto / adaptirano)

### Arhitektura i proces
- Monorepo: `platform/` (Laravel) + `mobile/` (Flutter) + root docs/spec.
- Spec-kit disciplina: constitution, spec, plan, data-model, tasks, quickstart.
- AGENTS pravila: spec prije koda, tenant izolacija, audit, bez tajni u repou.
- Docker split: app/worker/scheduler/postgres/redis/minio/mailpit (+ optional clamav).
- CI: Pint, Larastan, PHPUnit, Vite build, migracije + schema drift check, gitleaks.
- Deploy: GitHub Actions `workflow_run` nakon uspješnog CI, Coolify webhook.

### Domen obrasci koji se mapiraju na termine
- Tenant/organization model i `organization_id` obaveza.
- Booking kapacitet (resursi, konflikti, transakcijska zaštita) — dental booking logika se mapira na usluga+osoblje+lokacija.
- Audit log / append-only pristup.
- Public API pattern (bez auth za javni profil/slotovi) + rate limit.
- Notification adapter pattern (kanal interfejs, config-driven, fail-closed bez kredencijala).

### Direktno kopirano (starter kod)
- `.github/workflows/ci.yml`, `.github/workflows/deploy.yml` (adaptirani nazivi/env).
- `docker-compose.yml`, `docker-compose.prod.yml` (adaptirani nazivi).
- `AGENTS.md` (adaptiran za Termini domen).
- `platform/config/notifications.php`.
- `platform/app/Domain/Notifications/*` adapteri (Telegram, Viber, WhatsApp, SMS/Infobip, Null, config, exceptions, provider response).
- `platform/app/Http/Controllers/Webhooks/TelegramWebhookController.php`, `ViberWebhookController.php`, `InfobipDeliveryReportController.php`.
- `platform/app/Console/Commands/TelegramSetup.php`.
- `platform/app/Enums/NotificationChannel.php`.

> Napomena: kopirani notification fajlovi sadrže dental-specifične komentare/model reference (Appointment/PatientIdentity) i moraju se prilagoditi Booking/Client modelima u Fazi 3 (task T302/T303).

## 2) Iz TerminPlus (funkcionalni parity target)

Izvor: https://terminplus.net/ (javni marketing sadržaj).

### Ključne funkcionalnosti za kopiranje
- Online rezervacije bez poziva/poruka.
- Dvije aplikacije/perspektive: klijent i vlasnik.
- Automatski podsjetnici.
- Izvještaji: promet, klijenti, usluge, zaposleni.
- Više zaposlenih, raspored po zaposlenom.
- Ručna rezervacija (telefon/poruka).
- Dinamičke/prilagodljive usluge i trajanja.
- Lista čekanja.
- Komunikacija/prepiska vezana za rezervaciju.
- Pravila rezervacije i tok rada (potvrda/odbijanje/pomjeranje).
- Podrška za industrije: saloni, wellness, ordinacije/savjetovanja, veterina, servisi, smještaj (generički uslužni model).

### UX poruke
- "Rezervacije, klijenti i raspored. Sve na jednom mjestu."
- Brz početak / asistirano postavljanje.
- Manje no-show termina kroz podsjetnike.

## 3) Iz Buky (funkcionalni parity target)

Izvor: https://buky.me/ i https://buky.me/pricing/ .

### Ključne funkcionalnosti za kopiranje
- Self-service booking forma (usluga, termin, zaposlenik).
- Link/vidžet za web i Instagram.
- Automatski SMS/email podsjetnici.
- Pravila: pauze, odmori, otkazivanja, obrasci.
- Više lokacija, jedan raspored.
- Tim rasporedi bez preklapanja.
- Klijentske napomene (rođendan, preference) uz privatnost.
- Cjenovni model po planu (start/rast/pro), limiti članova/rezervacija/lokacija.
- Payment/depoziti (kasnija faza).
- User portal, pametni podsjetnici, AI asistencija setupa (kasnije faze).

### Diferencijator za Termini
- Uz Buky/TerminPlus parity: Telegram/Viber/WhatsApp kanalna kaskada (već pripremljeni adapteri iz dental-saas).
- Multi-tenant platform admin + API-first za Flutter.

## 4) MVP rez (šta radimo prvo)

1. Tenant + lokacija + usluge + osoblje + raspored.
2. Public booking bez double-bookinga.
3. Owner panel kalendar/ručna rezervacija/statusi.
4. Email podsjetnici; zatim messaging adapter integracija.
5. Javni profil/link/vidžet.
6. Izvještaji i plan/limiti.

Sve što nije u ovom rezu ide kroz `tasks.md` fazno.
