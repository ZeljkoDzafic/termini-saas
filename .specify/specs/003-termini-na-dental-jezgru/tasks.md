# Tasks — Spec 003 Termini v2 na jezgru dental-saas

Status: `[ ]` todo, `[~]` u toku, `[x]` gotovo, `[!]` blokirano.

## Faza A — Prenos jezgra (bez novih funkcija)

- [ ] A01 (PODEŠAVANJE: ručno kreirati granu) Grana `legacy/mvp-v1` sa trenutnim `main` (čuvanje MVP koda).
- [x] A02 Kopirati `dental-saas/platform` u `termini-saas/platform` (bez `vendor`, `node_modules`, `.env`); `mobile/` iz dental-saas ako postoji.
- [x] A03 Ukloniti klinički domen: migracije/tabele encounters, clinical_notes, allergies, medications, conditions, observations, tooth_events, treatment_plans, procedures, lab_orders, treatment_consents, triage, emergency, consent_grants; pripadajući modeli, servisi, Filament resursi, testovi, prevodi. Nova jedinstvena početna migracija (prije produkcije nema podataka koje treba čuvati).
- [x] A04 Preimenovati: Practice → Business (panel `/business`), patient → client, dentist → staff, chair → resource; RLS varijabla `termini.organization_id`; uloge owner_admin, staff, reception, finance.
- [x] A05 Prevodi (bs, hr, sr, sr-Cyrl, me, mk, sl, en) bez stomatoloških termina; javni sajt i SEO tekstovi za uslužne djelatnosti.
- [~] A06 (PODEŠAVANJE: CI/Billing; lokalno Pint, PHPStan i PHPUnit zeleni, `SchemaDriftTest` zelen) Zeleni CI: Pint, PHPStan max, PHPUnit (uključujući tenant-isolation), `db/schema.sql` bez drifta, `deploy:check`.
- [x] A07 Demo seeder: 3 biznisa (frizerski salon, kozmetički studio, fizioterapija) sa sintetičkim klijentima i terminima.

## Faza B — Prenos iz termini MVP-a

- [x] B01 Pravila rezervacije (min. najava, max. unaprijed, rok otkazivanja) na nivou biznisa — T-03.
- [x] B02 Idempotency key na javnoj rezervaciji (ako dental-saas nema ekvivalent).
- [x] B03 Postavke biznisa: zbirna stranica `Filament/Practice/Pages/BusinessSettings.php` (kartice samo za stranice kojima korisnik smije pristupiti), test `tests/Feature/Filament/BusinessSettingsPageTest.php`; same postavke ostaju na svojim stranicama (Lokacije: pravila rezervacije, Javni profil, CRM, Plan i potrošnja).
- [x] B04 Lista čekanja: uskladiti sa `waitlist_entries` iz dental-saas, obavijest kad se slot oslobodi.

## Faza C — Paritet sa konkurencijom

- [x] C01 T-01 djelatnost i predlošci usluga (spec 005, Presetovi).
- [x] C02 T-02 način potvrde po usluzi (`booking_mode` direct/indirect) i zadani način na nivou biznisa (`crm_settings.default_booking_mode`, stranica CRM postavke; `DefaultBookingModeTest`).
- [x] C03 T-03 limit rezervacija po danu (lokacija, usluga, pružalac) + samoposluga klijenta.
- [x] C04 T-06 vidžet + QR: QR i kratki link sa UTM gotovi; vidžet postoji (`routes/public/widget.php`, `BookingWidgetTest`), JSON API u ugovoru (`OpenApiContractTest`).
- [x] C05 T-07 CRM klijenata (oznake, bilješke, lojalnost, segmenti, nedolasci).
- [x] C06 T-08 prepiska (uz termin, šabloni, masovne obavijesti uz opt-in).
- [x] C07 T-11 SaaS planovi, probni period, limiti.

## Faza D — Diferencijatori

- [x] D01 T-04 segmentirane usluge: pasivne faze (000096) i grupni termini (000097), ADR T-0001; ostatak u ADR dopuni.
- [~] D02 T-05 varijante (000095) gotove; upitnik je `preset_forms` (O01), vezivanje upitnika za uslugu nije napravljeno.
- [~] D05 T-12 Google Calendar sync: adapter + OAuth + push/pull iza feature flag-a, testirano fake-om; nije pokrenuto protiv pravog Googlea.
- [x] D03 T-09 paketi i bonovi.
- [x] D04 T-10 depozit.
- [ ] D06 (KOD, veliko, nije urađeno) Mobilna app (Flutter) za klijente i vlasnika nad istim API-jem.

## Faza E — Produkcija

- [ ] E01 Coolify projekat "termini" (app, worker, scheduler, migrate, clamav), baza na DB serveru, backup, GlitchTip, Uptime Kuma.
- [ ] E02 Domen, e-mail (SMTP/Brevo), SMS (Infobip), Telegram/Viber bot.
- [ ] E03 Pravni tekstovi (impressum, privatnost, uslovi) sa podacima Technetis s.p.

## Stanje 2026-12-10 (PR #1-#4 merge-ovani u `main`)

- PR #1 `chore/termini-p0-cleanup`: zeleni CI (Pint, PHPStan), neutralni tekstovi, fiskalna stavka, `DEPLOYMENT.md` (A04-A05 djelimično, A07, B01).
- PR #2 `feature/termini-billing-plans-deposits`: planovi, probni period i limiti (C07/T-11, P2-03), depozit (D04/T-10, migracija 000042), paketi i bonovi (D03/T-09, migracija 000043).
- PR #3 `feature/termini-booking-crm-calendar`: limiti rezervacija (C03), QR i kratki link (C04, migracija 000045), CRM (C05, migracija 000046), prepiska (C06), ponude sa liste čekanja, odgovor na recenziju (000049), online sastanak (000050), ICS i Google Calendar sync adapter (D05, 000051), messaging tabele (000052).
- PR #4 `feature/termini-design-locale`: Termini identitet (indigo + koral), logo i PWA ikone, javna tamna tema, sr latinica kao podrazumijevana, landing za uslužne djelatnosti.
- Otvoreno (nastavak u spec 004): C01/C02 djelatnost i način potvrde, D01/D02 segmentirane usluge i varijante, D05 provjera na pravom Googleu, D06 mobilna app, faza E (produkcija), A06 puni zeleni CI, RLS za `waitlist_entries` i `reviews`, cjenovna odluka (`docs/product/OPEN-DECISIONS.md`).
- Faze 1-4 plana do produkcije ispod: duplirani stari redovi uklonjeni; vrijedi označeno stanje.

## Stanje 2026-12-09

- [x] A01–A03 prenos jezgra i uklanjanje kliničkog domena (main).
- [~] A04–A05 rebrand: rute i panel gotovi. Branch `chore/termini-p0-cleanup`: korisnički vidljivi tekstovi u svih 7 jezika (bs, hr, sr, sr-Cyrl, sl, mk, en) očišćeni od stomatoloških pojmova, uklonjeni dental članci uputstava (odontogram, laboratorija, saglasnosti), uklonjeni neiskorišteni odontogram ključevi. Ostaje: interni nazivi (uloga `dentist`, `team_role_dental_*`, `portal_scope_dental_history`, `OwnerAsDentistService`, `resource_type=chair`, kodovi kategorija usluga, `Clinical` namespace, komentari u kodu), "ordinacija/Practice" u nazivima ruta panela, preostali `practice`/MKB-10/dijagnoze izvještaji, `me` jezik (nije dodan).
- [x] B01 pravila rezervacije (minimalna najava, najviše dana unaprijed) — migracija 000041.
- [x] B02 idempotentnost: postoji (PublicBookingService vraća isti termin za dupli zahtjev + exclusion constraint).
- [x] B04 lista čekanja: postoji u jezgru.
- [x] A07 (djelimično) demo seeder: frizerski salon (glavni demo) + 4 dodatna biznisa sa katalozima frizer/kozmetika/fizioterapija (`DemoSeeder`); `DemoScheduleSeeder` ispravljen da koristi demo-salon-glow (ranije je tražio nepostojeći slug).
- [x] Fiskalizacija: `generic_item_name` neutralan (`Usluga`), poreske oznake isključivo iz konfiguracije i uz potvrdu ovlaštenog servisera; nijedna jurisdikcija nije uključena.
- [x] CI: Postgres servis usklađen s `phpunit.xml` (`termini` / `termini_testing`); Pint zelen.
- [x] `docs/operations/DEPLOYMENT.md` napisan (referenciran iz CI/deploy komentara).
- [ ] A06 puni zeleni CI: lokalno su pokrenuti Pint i PHPStan; PHPUnit rezultat vidi izvještaj; `db/schema.sql` drift job i `deploy:check` nisu pokrenuti.
- [x] T-11 / P2-03 planovi (`config/plans.php`: free, start, pro, business; limiti osoblja i lokacija se čitaju iz
  `config/pricing.php`), probni period 30 dana, limiti (osoblje, lokacije, termini mjesečno, poruke podsjetnika i
  kanali), funkcije po planu (depozit, bonovi, paketi). `EntitlementService` je fail-closed na Free (istekao probni
  period, otkazana ili nepoznata pretplata, biznis bez pretplate). Tvrda granica je Eloquent observer na
  kreiranju; panel pokazuje poruku prije snimanja. Stranica "Plan i potrošnja" + platform panel "Pretplate".
  Nema prave naplate pretplate: bez konfigurisanog gateway-a plan dodjeljuje platform admin. Odluka o cijenama
  ostaje vlasniku (`config/pricing.php`).
- [x] T-10 / P4-02 depozit (migracija 000042): po usluzi fiksni iznos ili %, status `held` do uplate (rok
  `locations.deposit_hold_minutes`, najviše 15 min), plaćanje kroz postojeći gateway sloj, povrat po
  `patient_cancel_notice_hours`, uplata se prebacuje na račun završenog termina. Radi samo uz podešen gateway i plan
  sa funkcijom. Monri/Skrill integracije nemaju refund pa je povrat `refund_pending` dok osoblje ne potvrdi isplatu.
- [x] T-09 / P4-03 paketi i poklon-bonovi (migracija 000043): ponuda paketa, prodaja klijentu, bon sa kodom i saldom,
  istek, iskorištenje pri naplati računa (`payments.method` voucher/package), dnevnici samo za dopisivanje.
  Otvoreno: paket se troši pri naplati računa, ne automatski pri rezervaciji (spec T-09 acceptance).

## Plan do produkcije (detalji: docs/product/PLAN-DO-PRODUKCIJE.md)

### Faza 1 — testiranje
- [~] P1-01 ukloniti stomatološki tekst iz prevoda i view-ova (prevodi i uputstva gotovi; ostaci su interni nazivi, vidi Stanje)
- [x] P1-02 demo seeder: salon, kozmetika, fizioterapija
- [ ] P1-03 Coolify projekat termini + baza + backup + GlitchTip + Kuma
- [ ] P1-04 deploy:check zelen na serveru
- [~] P1-05 smoke test kroz preglednik sa snimcima (lokalni headless snimci u `marketing/screenshots/`; smoke na serveru čeka deploy)

### Faza 2 — light produkcija
- [ ] P2-01 e-mail i SMS nalog, Telegram/Viber bot
- [ ] P2-02 domen, HTTPS, pravni tekstovi
- [x] P2-03 planovi, probni period 30 dana, limiti
- [x] P2-04 onboarding po djelatnosti (T-01, preset pri registraciji)
- [x] P2-05 marketing stranica /za-biznise sa poređenjem i cijenama

### Faza 3 — male funkcije iznad konkurencije
- [x] P3-01 QR kod i kratki link
- [x] P3-02 CRM: oznake, rođendan, posjete (potrošnja čeka Billing)
- [x] P3-03 limit rezervacija po danu
- [x] P3-04 prepiska uz termin

### Faza 4 — diferencijatori
- [x] P4-01 segmentirane usluge (jak model): vidi D01
- [~] P4-04 Google Calendar sync (adapter, flag; nije verifikovano na pravom Googleu)
- [x] P4-02 depozit na online rezervaciji
- [x] P4-03 paketi i poklon-bonovi
- [ ] P4-05 mobilna app (Flutter)

## Grana feature/termini-booking-crm-calendar (2026-12-09)

Detalji, hook-ovi za Billing i ograničenja: `docs/product/CRM-KONKURENCIJA.md`.
