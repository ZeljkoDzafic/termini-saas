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
- [x] T207 Concurrency test (`BookingConcurrencyTest`, `MultiResourceConcurrencyTest` sa stvarno odvojenom konekcijom; DB constraint).

## Faza 3 — Notifications

- [x] T301 Email potvrda termina.
- [~] T302 Messaging adapteri (Telegram/Viber/WhatsApp/SMS) kopirani/pripremljeni — potrebno produkcijsko povezivanje na tokove.
- [x] T303 Notification logs + audit pregled u adminu.
- [x] T304 Opt-in tokovi za Telegram/Viber (webhook + token) i WhatsApp (poruka sa tokenom, `wa.me` link); produkcijska provjera traži naloge (X03).
- [x] T305 Reminder scheduler command (`bookings:send-reminders`, hourly).

## Faza 4 — Public web & directory

- [x] T401 Landing + public business profile (`/b/{slug}`).
- [x] T402 Booking flow (usluga -> osoblje -> termin -> podaci -> potvrda).
- [x] T403 Directory pretraga (`PracticeSearchService`, filter djelatnosti, geo).
- [x] T404 SEO: meta, sitemap, robots, JSON-LD, OG po jeziku (slike su dizajnerski asset).
- [x] T405 "Rezerviši bez registracije" + signed manage/cancel link.

## Faza 5 — Client portal & mobile

- [x] T501 Klijent login (`PatientLogin`, e-mail kod); telefonski OTP nije provjeren.
- [x] T502 Klijentski portal (`PatientPortal`).
- [ ] T503 (KOD, veliko, nije urađeno; vidi razvrstavanje u spec 004) Flutter: API client, auth, direktorijum, booking, my appointments.
- [ ] T504 (klijentski push nije urađen; staff push je iza `MOBILE_PUSH_ENABLED`) Push notifikacije (FCM/APNs) + deep link.

## Faza 6 — Reports/admin

- [x] T601 Dashboard widget (današnji/predstojeći/klijenti/prihod).
- [x] T602 Izvještaji po usluzi/osoblju/lokaciji (dokaz: stranica `platform/app/Filament/Practice/Pages/Reports.php`, `Domain/Billing/PracticeReport.php` i `AppointmentBreakdownReport.php`, CSV izvoz prihoda i raščlambe po usluzi/osoblju/lokaciji; test `tests/Feature/Filament/PracticeReportsTest.php`).
- [x] T603 Platform admin: biznisi (suspenzija), pretplate, korisnici, licence, recenzije, kampanje.
- [x] T604 Audit log pregled.

## TerminPlus/Buky parity (MVP status)

- [x] Online rezervacije bez poziva/poruka.
- [ ] Aplikacija za klijente (Flutter).
- [x] Web admin za vlasnika/osoblje (Filament).
- [x] Email potvrda + podsjetnik (scheduler).
- [x] Izvještaji (vidi T602).
- [x] Zaposleni + rasporedi + odsustva.
- [x] Ručna rezervacija.
- [x] Više zaposlenih/lokacija (model + admin).
- [x] Prilagodljive usluge/trajanja/bufferi.
- [x] Lista čekanja.
- [~] Prepiska/kanali (adapteri pripremljeni).
- [x] Pravila rezervacije/otkazivanja (osnova).

## Preostalo za "full production"

- [x] Role/policy hardening po ulozi (dokaz: matrica uloga `platform/tests/Feature/Authorization/role-matrix.json` + `RolePolicyMatrixTest`, `AccessEvaluatorTest`, tenant izolacija `TenantIsolationTest`/`CrossTenantRlsTest`).
- [x] Settings UI za organizaciju (dokaz: zbirna stranica `Filament/Practice/Pages/BusinessSettings.php` + `BusinessSettingsPageTest`; pravila rezervacije i vremenska zona su na Lokaciji (`LocationForm`), branding na Javnom profilu (`PublicProfile`)).
- [x] Detaljni izvještaji + export (vidi T602).
- [x] Public directory + SEO sitemap/OG.
- [~] WhatsApp/Viber/Telegram/SMS: kod i opt-in gotovi; produkcijsko povezivanje i šabloni su TREĆA STRANA (X03/X17).
- [~] Client portal (gotov) + mobile app (KOD, nije urađeno).
- [~] Depozit i recurring: kod gotov (X16/X23); Monri je TREĆA STRANA.
- [ ] Sentry/monitoring/alerts + backup restore: PODEŠAVANJE (runbook postoji u `docs/operations`).
