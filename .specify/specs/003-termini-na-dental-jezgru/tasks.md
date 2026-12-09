# Tasks — Spec 003 Termini v2 na jezgru dental-saas

Status: `[ ]` todo, `[~]` u toku, `[x]` gotovo, `[!]` blokirano.

## Faza A — Prenos jezgra (bez novih funkcija)

- [ ] A01 Grana `legacy/mvp-v1` sa trenutnim `main` (čuvanje MVP koda).
- [ ] A02 Kopirati `dental-saas/platform` u `termini-saas/platform` (bez `vendor`, `node_modules`, `.env`); `mobile/` iz dental-saas ako postoji.
- [ ] A03 Ukloniti klinički domen: migracije/tabele encounters, clinical_notes, allergies, medications, conditions, observations, tooth_events, treatment_plans, procedures, lab_orders, treatment_consents, triage, emergency, consent_grants; pripadajući modeli, servisi, Filament resursi, testovi, prevodi. Nova jedinstvena početna migracija (prije produkcije nema podataka koje treba čuvati).
- [ ] A04 Preimenovati: Practice → Business (panel `/business`), patient → client, dentist → staff, chair → resource; RLS varijabla `termini.organization_id`; uloge owner_admin, staff, reception, finance.
- [ ] A05 Prevodi (bs, hr, sr, sr-Cyrl, me, mk, sl, en) bez stomatoloških termina; javni sajt i SEO tekstovi za uslužne djelatnosti.
- [ ] A06 Zeleni CI: Pint, PHPStan max, PHPUnit (uključujući tenant-isolation), `db/schema.sql` bez drifta, `deploy:check`.
- [ ] A07 Demo seeder: 3 biznisa (frizerski salon, kozmetički studio, fizioterapija) sa sintetičkim klijentima i terminima.

## Faza B — Prenos iz termini MVP-a

- [ ] B01 Pravila rezervacije (min. najava, max. unaprijed, rok otkazivanja) na nivou biznisa — T-03.
- [ ] B02 Idempotency key na javnoj rezervaciji (ako dental-saas nema ekvivalent).
- [ ] B03 Stranica Postavke biznisa (sa provjerom uloge owner_admin).
- [ ] B04 Lista čekanja: uskladiti sa `waitlist_entries` iz dental-saas, obavijest kad se slot oslobodi.

## Faza C — Paritet sa konkurencijom

- [ ] C01 T-01 djelatnost i predlošci usluga.
- [ ] C02 T-02 način potvrde (automatski/ručno) po biznisu i usluzi.
- [x] C03 T-03 limit rezervacija po danu (lokacija, usluga, pružalac) + samoposluga klijenta.
- [~] C04 T-06 vidžet + QR: QR i kratki link sa UTM gotovi; vidžet je već postojao.
- [x] C05 T-07 CRM klijenata (oznake, bilješke, lojalnost, segmenti, nedolasci).
- [x] C06 T-08 prepiska (uz termin, šabloni, masovne obavijesti uz opt-in).
- [ ] C07 T-11 SaaS planovi, probni period, limiti.

## Faza D — Diferencijatori

- [ ] D01 T-04 segmentirane usluge (jak model: booking transakcija).
- [ ] D02 T-05 varijante i upitnik.
- [ ] D03 T-09 paketi i bonovi.
- [ ] D04 T-10 depozit.
- [~] D05 T-12 Google Calendar sync: adapter + OAuth + push/pull iza feature flag-a, testirano fake-om; nije pokrenuto protiv pravog Googlea.
- [ ] D06 Mobilna app (Flutter) za klijente i vlasnika nad istim API-jem.

## Faza E — Produkcija

- [ ] E01 Coolify projekat "termini" (app, worker, scheduler, migrate, clamav), baza na DB serveru, backup, GlitchTip, Uptime Kuma.
- [ ] E02 Domen, e-mail (SMTP/Brevo), SMS (Infobip), Telegram/Viber bot.
- [ ] E03 Pravni tekstovi (impressum, privatnost, uslovi) sa podacima Technetis s.p.

## Stanje 2026-12-09

- [x] A01–A03 prenos jezgra i uklanjanje kliničkog domena (main).
- [~] A04–A05 rebrand: rute i panel gotovi; ostaci u prevodima → P1-01.
- [x] B01 pravila rezervacije (minimalna najava, najviše dana unaprijed) — migracija 000041.
- [x] B02 idempotentnost: postoji (PublicBookingService vraća isti termin za dupli zahtjev + exclusion constraint).
- [x] B04 lista čekanja: postoji u jezgru.

## Plan do produkcije (detalji: docs/product/PLAN-DO-PRODUKCIJE.md)

### Faza 1 — testiranje
- [ ] P1-01 ukloniti stomatološki tekst iz prevoda i view-ova
- [ ] P1-02 demo seeder: salon, kozmetika, fizioterapija
- [ ] P1-03 Coolify projekat termini + baza + backup + GlitchTip + Kuma
- [ ] P1-04 deploy:check zelen na serveru
- [ ] P1-05 smoke test kroz preglednik sa snimcima

### Faza 2 — light produkcija
- [ ] P2-01 e-mail i SMS nalog, Telegram/Viber bot
- [ ] P2-02 domen, HTTPS, pravni tekstovi
- [ ] P2-03 planovi, probni period 30 dana, limiti
- [ ] P2-04 onboarding po djelatnosti (T-01)
- [ ] P2-05 marketing stranica /za-biznise sa poređenjem i cijenama

### Faza 3 — male funkcije iznad konkurencije
- [x] P3-01 QR kod i kratki link
- [x] P3-02 CRM: oznake, rođendan, posjete (potrošnja čeka Billing)
- [x] P3-03 limit rezervacija po danu
- [x] P3-04 prepiska uz termin

### Faza 4 — diferencijatori
- [ ] P4-01 segmentirane usluge (jak model)
- [ ] P4-02 depozit na online rezervaciji
- [ ] P4-03 paketi i poklon-bonovi
- [~] P4-04 Google Calendar sync (adapter, flag; nije verifikovano na pravom Googleu)
- [ ] P4-05 mobilna app (Flutter)

## Grana feature/termini-booking-crm-calendar (2026-12-09)

Detalji, hook-ovi za Billing i ograničenja: `docs/product/CRM-KONKURENCIJA.md`.
