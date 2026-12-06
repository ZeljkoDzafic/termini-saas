# Tasks — Termini SaaS Core Platform

Status legenda: `[ ]` todo, `[~]` in progress, `[x]` done, `[!]` blocked.

## Faza 0 — Foundation

- [ ] T001 Kreirati Laravel 12 aplikaciju u `platform/` (PHP 8.4), Filament 4, Pest/PHPUnit.
- [ ] T002 Dockerize `platform/` (FrankenPHP), dodati `docker/entrypoint.sh`, prilagoditi compose.
- [ ] T003 Postaviti CI (Pint, Larastan level max, tests, Vite build, schema drift, gitleaks) — workflow već kopiran, uskladiti sa stvarnim `platform/` skeletonom.
- [ ] T004 Uvesti bazne modele/migracije: users, organizations, organization_user.
- [ ] T005 Auth + tenancy context (active organization) + policy osnova.
- [ ] T006 Filament panel `/app` (tenant) i `/platform` (super admin) shell.

## Faza 1 — Catalog & Staff

- [ ] T101 Locations + opening hours CRUD (Filament).
- [ ] T102 Services CRUD (trajanje, bufferi, cijena, aktivnost, javnost).
- [ ] T103 Staff profiles + kompetencije (staff_service) + lokacije.
- [ ] T104 Staff schedules + time off.
- [ ] T105 Public read API za usluge/osoblje/lokacije (tenant scoped by slug).

## Faza 2 — Booking engine (P0 kritično)

- [ ] T201 Slot engine service: izračun dostupnih termina.
- [ ] T202 DB zaštita: `tstzrange` + exclusion constraint za staff overlap.
- [ ] T203 Booking API: create appointment (requested/confirmed po pravilima).
- [ ] T204 Idempotency key / anti-double-submit.
- [ ] T205 Reschedule/cancel/no-show/complete sa audit eventima.
- [ ] T206 Tenant isolation tests (A ne vidi B).
- [ ] T207 Concurrency test: dva paralelna pokušaja za isti slot => jedan uspijeh.

## Faza 3 — Notifications

- [ ] T301 Email potvrda i podsjetnik (Laravel mail + queue).
- [ ] T302 Ugraditi kopirane messaging adaptere (Telegram/Viber/WhatsApp/SMS) u `platform/` app container.
- [ ] T303 Notification logs + delivery status webhook (Infobip) mapiranje.
- [ ] T304 Opt-in tokovi za Telegram/Viber/WhatsApp (token link + webhook).
- [ ] T305 Reminder scheduler (24h/2h configurable).

## Faza 4 — Public web & directory

- [ ] T401 Landing + public business profile (`/{slug}`).
- [ ] T402 Booking flow (usluga -> osoblje -> termin -> podaci -> potvrda).
- [ ] T403 Directory pretraga po gradu/kategoriji/usluzi.
- [ ] T404 SEO osnovice, OG, sitemap.
- [ ] T405 "Rezerviši bez registracije" + opcioni klijentski nalog.

## Faza 5 — Client portal & mobile

- [ ] T501 Klijent login (email/phone OTP).
- [ ] T502 Moji termini: predstojeći/historija, otkaži/pomjeri.
- [ ] T503 Flutter: API client, auth, direktorijum, booking, my appointments.
- [ ] T504 Push notifikacije (FCM/APNs) + deep link.

## Faza 6 — Reports/admin

- [ ] T601 Owner dashboard: danas, sedmica, popunjenost, no-show.
- [ ] T602 Izvještaji: prihod, termini po usluzi/osoblju/lokaciji.
- [ ] T603 Platform admin: tenants, planovi, limiti, suspenzija.
- [ ] T604 Audit log pregled.

## TerminPlus parity checklist (iz javnog marketinga)

- [ ] Online rezervacije bez poziva/poruka.
- [ ] Aplikacija za klijente (iOS/Android) — Flutter.
- [ ] Aplikacija za vlasnika (web/panel; desktop/mobile kasnije).
- [ ] Automatski podsjetnici.
- [ ] Izvještaji (promet, klijenti, usluge, zaposleni).
- [ ] Upravljanje zaposlenima i rasporedima.
- [ ] Ručna rezervacija od strane vlasnika.
- [ ] Podrška za više zaposlenih/lokacija.
- [ ] Prilagodljive usluge/trajanja.
- [ ] Lista čekanja.
- [ ] Prepiska/komunikacija povezana sa rezervacijom.
- [ ] Pravila rezervacije (najranije/najkasnije, otkazivanje).

## Copy/adapt iz dental-saas

- [x] CI/CD workflow obrasci kopirani.
- [x] Docker compose obrasci kopirani.
- [x] AGENTS/constitution/spec-kit struktura postavljena.
- [x] Messaging adapteri (Telegram/Viber/WhatsApp/SMS) kopirani kao polazna baza.
- [ ] Očistiti dental-specifične reference u kopiranim adapterima (Appointment/PatientIdentity -> Booking/Client).
- [ ] Dodati generički BookingReminder service + template composer.
- [ ] Dodati README za notifikacione adaptere i env varijable.
