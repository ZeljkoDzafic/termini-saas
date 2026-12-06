# Tasks — Termini SaaS Core Platform

Status legenda: `[ ]` todo, `[~]` in progress, `[x]` done, `[!]` blocked.

## Faza 0 — Foundation

- [x] T001 Kreirati Laravel 12 aplikaciju u `platform/` (PHP 8.4 target), Filament 4, PHPUnit.
- [x] T002 Dockerize `platform/` (Dockerfile + entrypoint), prilagoditi compose.
- [x] T003 Postaviti CI (Pint, tests, Vite build, Postgres migration smoke, gitleaks) — workflow pojednostavljen za scaffold.
- [x] T004 Uvesti bazne modele/migracije: users, organizations, organization_user.
- [x] T005 Auth + tenancy context (active organization) + osnovni scope.
- [x] T006 Filament panel `/admin` (tenant admin) shell.

## Faza 1 — Catalog & Staff

- [x] T101 Locations CRUD (Filament).
- [x] T102 Services CRUD (trajanje, bufferi, cijena, aktivnost, javnost).
- [x] T103 Staff profiles + kompetencije (staff_service) + lokacije.
- [x] T104 Staff schedules + time off + opening hours.
- [x] T105 Public read API za usluge/osoblje/lokacije (tenant scoped by slug).

## Faza 2 — Booking engine (P0 kritično)

- [x] T201 Slot engine service: izračun dostupnih termina.
- [x] T202 DB zaštita: `tstzrange` + exclusion constraint za staff overlap (Postgres migration).
- [x] T203 Booking API: create appointment (confirmed po defaultu).
- [x] T204 Idempotency key / anti-double-submit.
- [x] T205 Status tokovi (confirm/complete/cancel/no-show) + audit eventi + cancel policy.
- [x] T206 Tenant isolation osnovni test.
- [~] T207 Concurrency test (DB constraint postoji; dodatni paralelni test za Postgres CI).

## Faza 3 — Notifications

- [x] T301 Email potvrda termina.
- [~] T302 Messaging adapteri (Telegram/Viber/WhatsApp/SMS) kopirani/pripremljeni — potrebno produkcijsko povezivanje na tokove.
- [x] T303 Notification logs + audit pregled u adminu.
- [ ] T304 Opt-in tokovi za Telegram/Viber/WhatsApp (token link + webhook) za booking domen.
- [x] T305 Reminder scheduler command (`bookings:send-reminders`, hourly).

## Faza 4 — Public web & directory

- [x] T401 Landing + public business profile (`/b/{slug}`).
- [x] T402 Booking flow (usluga -> osoblje -> termin -> podaci -> potvrda).
- [ ] T403 Directory pretraga po gradu/kategoriji/usluzi.
- [~] T404 SEO osnovice (meta title/description) — sitemap/OG još.
- [x] T405 "Rezerviši bez registracije" + signed manage/cancel link.

## Faza 5 — Client portal & mobile

- [ ] T501 Klijent login (email/phone OTP).
- [ ] T502 Klijentski portal "Moji termini".
- [ ] T503 Flutter: API client, auth, direktorijum, booking, my appointments.
- [ ] T504 Push notifikacije (FCM/APNs) + deep link.

## Faza 6 — Reports/admin

- [x] T601 Dashboard widget (današnji/predstojeći/klijenti/prihod).
- [~] T602 Izvještaji po usluzi/osoblju/lokaciji (osnovni widget; detaljni reporti pending).
- [ ] T603 Platform admin: tenants, planovi, limiti, suspenzija.
- [x] T604 Audit log pregled.

## TerminPlus/Buky parity (MVP status)

- [x] Online rezervacije bez poziva/poruka.
- [ ] Aplikacija za klijente (Flutter).
- [x] Web admin za vlasnika/osoblje (Filament).
- [x] Email potvrda + podsjetnik (scheduler).
- [~] Izvještaji (osnovno).
- [x] Zaposleni + rasporedi + odsustva.
- [x] Ručna rezervacija.
- [x] Više zaposlenih/lokacija (model + admin).
- [x] Prilagodljive usluge/trajanja/bufferi.
- [x] Lista čekanja.
- [~] Prepiska/kanali (adapteri pripremljeni).
- [x] Pravila rezervacije/otkazivanja (osnova).

## Preostalo za "full production"

- [ ] Role/policy hardening po ulozi (owner/admin/reception/staff).
- [ ] Settings UI za organizaciju (pravila, timezone, branding).
- [ ] Detaljni izvještaji + export.
- [ ] Public directory + SEO sitemap/OG.
- [ ] WhatsApp/Viber/Telegram/SMS production wiring + opt-in + templates.
- [ ] Client portal OTP + mobile app.
- [ ] Payment/deposit integracija.
- [ ] Sentry/monitoring/alerts + backup runbook.
