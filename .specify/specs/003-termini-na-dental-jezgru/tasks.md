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
- [ ] C03 T-03 limit rezervacija po danu.
- [ ] C04 T-06 vidžet + QR.
- [ ] C05 T-07 CRM klijenata.
- [ ] C06 T-08 prepiska.
- [ ] C07 T-11 SaaS planovi, probni period, limiti.

## Faza D — Diferencijatori

- [ ] D01 T-04 segmentirane usluge (jak model: booking transakcija).
- [ ] D02 T-05 varijante i upitnik.
- [ ] D03 T-09 paketi i bonovi.
- [ ] D04 T-10 depozit.
- [ ] D05 T-12 Google Calendar sync.
- [ ] D06 Mobilna app (Flutter) za klijente i vlasnika nad istim API-jem.

## Faza E — Produkcija

- [ ] E01 Coolify projekat "termini" (app, worker, scheduler, migrate, clamav), baza na DB serveru, backup, GlitchTip, Uptime Kuma.
- [ ] E02 Domen, e-mail (SMTP/Brevo), SMS (Infobip), Telegram/Viber bot.
- [ ] E03 Pravni tekstovi (impressum, privatnost, uslovi) sa podacima Technetis s.p.
