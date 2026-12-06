# Tasks — Termini SaaS Core Platform

Status legenda: `[ ]` todo, `[~]` in progress, `[x]` done, `[!]` blocked.

## Faza 0 — Foundation

- [x] T001 Kreirati Laravel 12 aplikaciju u `platform/` (PHP 8.4 target), Filament 4, PHPUnit.
- [x] T002 Dockerize `platform/` (Dockerfile + entrypoint), prilagoditi compose.
- [x] T003 Postaviti CI (Pint, Larastan, tests, Vite build, schema drift, gitleaks) — workflow kopiran/adaptiran.
- [x] T004 Uvesti bazne modele/migracije: users, organizations, organization_user.
- [x] T005 Auth + tenancy context (active organization) + policy osnova (osnovno: current org + scoped resources).
- [x] T006 Filament panel `/admin` (tenant admin) shell.

## Faza 1 — Catalog & Staff

- [~] T101 Locations + opening hours CRUD (Filament) — model/migracija postoje, UI resource pending.
- [~] T102 Services CRUD (trajanje, bufferi, cijena, aktivnost, javnost) — Filament resource kreiran.
- [~] T103 Staff profiles + kompetencije (staff_service) + lokacije — Filament resource kreiran.
- [~] T104 Staff schedules + time off — modeli/migracije postoje, UI pending.
- [x] T105 Public read API za usluge/osoblje/lokacije (tenant scoped by slug).

## Faza 2 — Booking engine (P0 kritično)

- [x] T201 Slot engine service: izračun dostupnih termina.
- [x] T202 DB zaštita: `tstzrange` + exclusion constraint za staff overlap (Postgres migration).
- [x] T203 Booking API: create appointment (confirmed po defaultu).
- [ ] T204 Idempotency key / anti-double-submit.
- [~] T205 Reschedule/cancel/no-show/complete sa audit eventima — status polja + event tabela postoje; akcije/UI pending.
- [ ] T206 Tenant isolation tests (A ne vidi B).
- [ ] T207 Concurrency test: dva paralelna pokušaja za isti slot => jedan uspijeh.

## Faza 3 — Notifications

- [ ] T301 Email potvrda i podsjetnik (Laravel mail + queue).
- [~] T302 Ugraditi kopirane messaging adaptere (Telegram/Viber/WhatsApp/SMS) u `platform/` app container — kod kopiran, nije wired.
- [~] T303 Notification logs + delivery status webhook (Infobip) mapiranje — tabela + controller postoje, wiring pending.
- [ ] T304 Opt-in tokovi za Telegram/Viber/WhatsApp (token link + webhook).
- [ ] T305 Reminder scheduler (24h/2h configurable).

## Faza 4 — Public web & directory

- [x] T401 Landing + public business profile (`/{slug}` / `/b/{slug}`).
- [x] T402 Booking flow (usluga -> osoblje -> termin -> podaci -> potvrda) — MVP web forma.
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

- [x] Online rezervacije bez poziva/poruka (MVP).
- [ ] Aplikacija za klijente (iOS/Android) — Flutter.
- [~] Aplikacija za vlasnika (web/panel) — Filament admin MVP.
- [ ] Automatski podsjetnici.
- [ ] Izvještaji (promet, klijenti, usluge, zaposleni).
- [~] Upravljanje zaposlenima i rasporedima (osnova).
- [x] Ručna rezervacija od strane vlasnika (admin).
- [~] Podrška za više zaposlenih/lokacija (model podržava).
- [~] Prilagodljive usluge/trajanja (usluge + duration/buffer).
- [ ] Lista čekanja.
- [ ] Prepiska/komunikacija povezana sa rezervacijom.
- [ ] Pravila rezervacije (najranije/najkasnije, otkazivanje).

## Copy/adapt iz dental-saas

- [x] CI/CD workflow obrasci kopirani.
- [x] Docker compose obrasci kopirani.
- [x] AGENTS/constitution/spec-kit struktura postavljena.
- [x] Messaging adapteri (Telegram/Viber/WhatsApp/SMS) kopirani kao polazna baza.
- [~] Očistiti dental-specifične reference u kopiranim adapterima (većina očišćena; potrebno završno vezivanje).
- [ ] Dodati generički BookingReminder service + template composer.
- [x] Dodati README za notifikacione adaptere i env varijable.
