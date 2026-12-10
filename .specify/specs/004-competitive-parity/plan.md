# Plan — Spec 004 Paritet sa konkurencijom

Status: prijedlog (2026-12-10). Preporuka za ljudski pregled; procjene truda su grube (radni dani,
1 inženjer) i nisu validirane. Izvor: `PLAN-KONKURENCIJA-2026-12.md` (sekcije 3-6).

## Arhitektura (bez promjene stacka)

Modularni monolit (Laravel 12, PHP 8.4, Filament 4, PostgreSQL 17 sa RLS). Nova funkcionalnost ide u
postojeće domene:

- RLS: nova migracija `0001_01_01_000053_enable_rls_waitlist_reviews` po obrascu migracije `000013`
  (`ENABLE` + `FORCE ROW LEVEL SECURITY`, politika po `termini.organization_id`), isti DDL u `db/schema.sql`.
- Billing/Gateway: povrat (`GatewayRefund`) za Monri, idempotentan callback (`GatewayCallback`), `SettlementOutcome`.
- Notifications/Channels: ugovoreni provajder iza postojećeg opt-in sloja; limiti kanala u `config/plans.php`.
- Fiscalization: jedan sloj po jurisdikciji iza feature flag-a, fail-closed.
- Klijenti: Flutter (`mobile/`) nad javnim API-jem ili PWA poboljšanja; ADR-0016.

## Faze

### P0 — ova sedmica (do pilota)

| Stavka | Opis | Trud |
| --- | --- | --- |
| Z1 | GitHub Billing da CI radi; CI nad `main`, popraviti crveno | 0,5-2 |
| Z2 | Coolify, domen, TLS, managed PG/Redis, backup + restore, uptime, Sentry/GlitchTip | 3-4 |
| Z3 | Zahtjevi za Viber, WhatsApp, Apple/Play, Google OAuth, e-mail (SPF/DKIM/DMARC), Infobip | 1 + čekanje |
| Z4 | Advokat: uslovi, privatnost, DPA | 2-5 kal. |
| T-P0-1 | Cjenovna odluka (vlasnik) i usklađivanje koda/dokumenata | 0,5 |
| T-P0-2 | RLS za `waitlist_entries` i `reviews` (migracija 000053) | 0,5 |
| T-P0-3 | Čišćenje dental ostataka u javnom dijelu | 1 |
| T-P0-4 | Vizuelni pregled javnog sajta i panela (svijetlo/tamno, nova paleta) | 0,5 |

### P1 — 30 dana

Pilot s 10 biznisa; prva fiskalna jurisdikcija (oko 10 d uz servisera, Z5); provizije osoblja;
generičke forme i saglasnosti; Monri u produkciji s povratom depozita (Z7, 5-7 d); pregled mk/sl prevoda
izvornog govornika; PHPStan/CI higijena.

### P2 — 90 dana

Mobilna aplikacija (Flutter, 3-4 sedmice, Z6 Play nalog) ili jači PWA; Google Reserve i Meta Book dugme;
naplata pretplate; segmentirane usluge (T-04); marketplace SEO.

## Zavisnosti

- Treće strane: advokat, Meta/Viber/WhatsApp, Infobip, serviser fiskalizacije, Monri, Google/Play/Apple.
- Odluke vlasnika: cijene, fail-closed naspram "račun na uređaju", prva jurisdikcija i pilot gradovi.
- Interne: povrat depozita zavisi od Monri refund API-ja; fiskalizacija od memoa po jurisdikciji; mobilna
  aplikacija od stabilnog javnog API-ja (`contracts/openapi.yaml`).

## Rizici

| Rizik | Mjera |
| --- | --- |
| Merge-evi bez CI-ja i vizuelnog pregleda | Z1 prvo; lokalni Docker testovi dok CI ne proradi |
| Viber Business minimum oko 115 EUR mjesečno | uračunati u cijenu plana; provjeriti aktuelni cjenovnik |
| Cjenovna nesigurnost (30/60/90 naspram 25/49/89 KM) | odluka vlasnika; do tada ostaje `config/pricing.php` |
| Naslijeđeni nazivi (`dentist`, `PatientIntake`) cure u UI | audit prevoda; generičke forme (P1) |
| Podaci o konkurenciji zastarjeli | ponoviti provjeru prije pitch-a |
| Regulatorne tvrdnje (fiskalizacija) | memo "radi/ne radi/nepoznato" po državi, potvrda poreskog savjetnika |
| Mobilna app: 12 testera x 14 dana na Play | provjeriti aktuelno pravilo; planirati kalendarski |
