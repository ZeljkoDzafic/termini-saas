# Spec 004 — Paritet sa konkurencijom i put do pilota

Status: prijedlog (2026-12-10). Ovo je preporuka za ljudski pregled, ne definitivan zaključak.
Izvor: `PLAN-KONKURENCIJA-2026-12.md` (sekcija termini-saas, rađena nad `main` od 2026-12-10) provjerena
u kodu. Podaci o konkurenciji su sa javnih stranica, mogu biti zastarjeli ili pristrasni; pravne i
fiskalne tvrdnje nisu pravni savjet. Nastavlja spec 003 (jezgro, rebrand, planovi, depozit, paketi, CRM).

## Problem

Spec 003 je isporučio funkcionalno jezgro (PR #1-#4 u `main`), ali proizvod još ne može u pilot:
nema produkcije ni reference, nema mobilne aplikacije, online naplata radi samo uz konfigurisan
gateway, pretplata se ne naplaćuje, fiskalizacija nije ovjerena, a nekoliko tabela nema RLS. Cjenovnik u
repou i u planu produkcije se razlikuje. Konkurenti (TerminPlus oko 20 KM, Buky 49-159 KM; globalno Fresha,
Booksy, Treatwell) imaju mobilnu aplikaciju i promet klijenata koji imenik bez prometa nema.

## Korisnici

- Vlasnik malog biznisa (frizer, kozmetika, masaža, fizioterapija, trener) u BiH/regiji.
- Osoblje i recepcija (kalendar, čekaonica, naplata).
- Klijent (rezervacija bez nepotrebne prijave, podsjetnici, portal).
- Platform admin (planovi, pretplate, pregled rasta).

## Korisničke priče

| ID | Priča | Prioritet | Stanje u kodu (provjereno 2026-12-10) |
| --- | --- | --- | --- |
| P-01 | Kao vlasnik želim jednu jasnu cijenu pretplate | P0 | konflikt: `config/pricing.php` 30/60/90 KM naspram 25/49/89 KM u `PLAN-DO-PRODUKCIJE.md`; odluka vlasnika (OPEN-DECISIONS) |
| P-02 | Kao biznis želim da tuđi tenant ne može pročitati moju listu čekanja i recenzije | P0 | `waitlist_entries` i `reviews` nemaju RLS politiku (migracija 000013 ih ne pokriva) |
| P-03 | Kao posjetilac ne želim vidjeti stomatološke pojmove | P0 | prevodi i uputstva očišćeni; ostaju interni nazivi i `PatientIntake` forma |
| P-04 | Kao vlasnik želim pregledan javni sajt i panel u novoj paleti (indigo + koral), svijetlo i tamno | P0 | paleta u kodu; vizuelni pregled u pregledniku nije urađen |
| P-05 | Kao vlasnik želim da klijent plati depozit/pretplatu online uz povrat | P1 | depozit i gateway sloj postoje; Monri/Skrill bez refund-a (`refund_pending`); naplata pretplate ne postoji |
| P-06 | Kao vlasnik želim podsjetnike preko Viber/Telegram/WhatsApp/SMS | P1 | kanali (`Channels/*`) postoje i opt-in; nijedan nije ugovoren u produkciji |
| P-07 | Kao vlasnik želim provizije/plate osoblja | P1 | ne postoji (`commission` samo u tabelama CRM/depozita u drugom značenju) |
| P-08 | Kao vlasnik želim generičke forme i saglasnosti umjesto dental intake-a | P1 | `PatientIntake` je naslijeđen model |
| P-09 | Kao vlasnik želim fiskalni račun u svojoj državi | P1 | fail-closed, nijedna jurisdikcija nije uključena |
| P-10 | Kao klijent želim mobilnu aplikaciju | P2 | `mobile/` ne postoji; PWA postoji (`public/sw.js`) |
| P-11 | Kao vlasnik želim Google Reserve i Meta Book dugme | P2 | ne postoji |
| P-12 | Kao vlasnik želim segmentirane usluge (više dijelova jedne usluge) | P2 | nije započeto (T-04) |
| P-13 | Kao vlasnik želim naplatu pretplate (recurring) | P2 | ne postoji; plan dodjeljuje platform admin |

## Funkcionalni zahtjevi

- FR-1 Jedan cjenovnik: `config/pricing.php`, `config/plans.php`, javna stranica, `PLAN-DO-PRODUKCIJE.md` i
  testovi pokazuju iste iznose; odluka se bilježi u `docs/product/OPEN-DECISIONS.md`.
- FR-2 Sve tenant-scoped tabele imaju `organization_id` i RLS politiku; `waitlist_entries` i `reviews`
  dobijaju politiku migracijom `000053`, `db/schema.sql` u istom commitu, tenant-isolation test.
- FR-3 Javni tekstovi, view `for-practices` i `pricing.php` bez dental ostataka.
- FR-4 Povrat depozita kroz gateway (Monri) s idempotentnim callbackom: dupli callback = jedna uplata.
- FR-5 Podsjetnici najmanje jednim ugovorenim kanalom uz opt-in i limite plana.
- FR-6 Provizije osoblja po usluzi ili procentu, izvještaj po periodu.
- FR-7 Generičke forme i saglasnosti po djelatnosti (zamjena `PatientIntake`).
- FR-8 Fiskalizacija prve jurisdikcije iza feature flag-a, tek poslije memoa i ovjere servisera.
- FR-9 Mobilni klijent (Flutter nad javnim API-jem, ADR-0016) ili jači PWA.
- FR-10 Google Reserve i Meta Book dugme; marketplace SEO.

## Nefunkcionalni zahtjevi

- NFR-1 RLS i audit ostaju (Ustav §4, §7); novi kod bez raw upita mimo `organization_id`.
- NFR-2 Samo sintetički podaci u razvoju i stagingu.
- NFR-3 Pint, PHPStan level max i PHPUnit zeleni; `db/schema.sql` bez drifta (CI job `database`).
- NFR-4 Pristupačnost: kontrast AA za tekst u novoj paleti, svijetla i tamna tema.
- NFR-5 Idempotentnost svih webhookova i javnih rezervacija.
- NFR-6 Fail-closed za planove i fiskalizaciju.

## Kriteriji prihvatanja (cjelina)

1. CI zelen na `main` (zavisi od GitHub Billing odluke, vidi plan).
2. Tenant-isolation suite pokriva `waitlist_entries` i `reviews` (tenant B ne vidi niti upisuje u tenant A).
3. Jedan cjenovnik u kodu i dokumentima.
4. Sandbox plaćanje depozita s povratom; dupli callback ne duplira uplatu.
5. Pilot s 10 biznisa pokrenut; barem jedan kanal podsjetnika stvarno isporučuje poruke.
6. Vizuelni pregled javnog sajta i panela (svijetlo/tamno) uz snimke ekrana.

## Van opsega

- Vlastita AI analiza ili AI odluke o terminima (pravilo 1 iz AGENTS.md).
- Marketplace s provizijom na nove klijente (diferencijator je upravo odsustvo provizije).
- Zajednički Billing/Fiscalization paket za sva četiri proizvoda (Z8, tek kad prva jurisdikcija ide u produkciju).
- Zasebna odluka o imenu/žigu i `applicationId` (vlasnik).
- Pravni tekstovi i DPA (advokat, Z4) — ovdje samo zavisnost.
