# Tasks — Spec 004 Paritet sa konkurencijom

Status: `[ ]` todo, `[~]` u toku, `[x]` gotovo, `[!]` blokirano. Vlasnik: K = kod (agent/inženjer),
Č = čovjek (vlasnik/ops), T = treća strana. Trud u radnim danima (grubo, nevalidirano).

## P0

- [ ] X01 Z1 Riješiti GitHub Billing, pokrenuti CI nad `main`, popraviti crveno | 0,5-2 | Č, zatim K | CI zelen
- [ ] X02 Z2 Coolify, domen, TLS, managed PG/Redis, backup + probni restore, uptime, Sentry | 3-4 | Č | `/health` 200, restore uspješan, alarm u 5 min
- [ ] X03 Z3 Zahtjevi: Viber, WhatsApp, Apple/Play, Google OAuth, e-mail, Infobip | 1 + čekanje | Č + T | zahtjevi podneseni s datumom
- [ ] X04 Z4 Advokat: uslovi, privatnost, DPA, `LEGAL_REVIEWED=true` | 2-5 kal. | T | pisano odobrenje
- [x] X05 (odlučeno 2026-12-10: 25/49/89 KM) Cjenovna odluka; usklađeno `config/pricing.php`, `config/plans.php`, javnu stranicu, lang (7 jezika), testove, `PLAN-DO-PRODUKCIJE.md` | 0,5 | Č, zatim K | isti iznosi svuda
- [x] X06 RLS za `waitlist_entries` i `reviews`: migracija 000053 + `db/schema.sql` + tenant-isolation test | 0,5 | K | tenant B ne čita/upisuje
- [x] X07 Čišćenje dental ostataka u javnom dijelu (`pricing.php` komentari/ključevi, view `for-practices`, `PatientIntake` naziv u UI) | 1 | K | grep bez dental pojmova u UI/prevodima (grana close-code-tasks: korisniku vidljivi tekstovi neutralni; interni nazivi `team_role_dental_*`/`portal_scope_dental_history` ostaju namjerno)
- [ ] X08 Vizuelni pregled javnog sajta i panela u pregledniku (svijetlo/tamno, indigo + koral) | 0,5 | Č/K | snimci ekrana, kontrast AA
- [x] X09 PHPStan level max zelen (DemoSeeder tipovi) | 0,25 | K | `phpstan analyse` bez grešaka
- [x] X10 Pregled Codex komentara na PR #1-#4 (`docs/CODEX_REVIEW_2026-12.md`) | 0,25 | K | dokument s nalazima i statusom

## P1

- [ ] X11 Pilot s 10 biznisa | 10 kal. | Č | 10 aktivnih biznisa s terminima
- [ ] X12 Z5 Memo o fiskalizaciji po jurisdikciji (FBiH, RS, HR, Srbija) | 2 | Č + T | memo radi/ne radi/nepoznato
- [ ] X13 Prva fiskalna jurisdikcija iza flag-a | ~10 | K + T | račun ovjeren kod servisera u sandboxu
- [~] X14 Provizije osoblja (model, obračun, izvještaj) | 4-5 | K | izvještaj po periodu tačan na testnim podacima
  - Stanje (grana competitive-parity-code): kod gotov (migracija 000074, `CommissionCalculator`, pravila + stranica Provizije + CSV, testovi); izvještaj provjeren na testnim podacima. Ostaje pregled formule osnove sa vlasnikom (osnov = završene uplate na računima termina, fiksno po završenom terminu).
- [~] X15 Generičke forme i saglasnosti umjesto `PatientIntake` | 4-6 | K | forma po djelatnosti, bez dental polja
  - Stanje (grana competitive-parity-code): kod gotov (migracija 000073, `IntakeFormService`, `IntakeConsentService`, javna forma iz `preset_forms`, saglasnost sa verzijom/hash-em i opozivom, zdravstvena polja samo physio/massage_spa/tattoo uz saglasnost); nekorišteni `ui.intake_*` ključevi uklonjeni (close-code-tasks) i potpisan link na formu na potvrdi online zakazivanja; ostaje pregled tekstova saglasnosti (advokat).
- [~] X16 Z7 Monri u produkciji s povratom depozita; dupli callback = jedna uplata | 5-7 | K + T | sandbox plaćanje i povrat
  - Stanje (grana competitive-parity-code): `RefundGateway` + fake + `refund_pending` tok gotovi (iza `PAYMENTS_REFUND_DRIVER`); Monri/Skrill adapteri namjerno bacaju dok API dokumentacija nije potvrđena (treća strana).
- [ ] X17 Podsjetnici bar jednim ugovorenim kanalom u produkciji (Telegram/Viber/SMS) | 2 | K + T | poruka stiže, opt-in i limiti poštovani
- [ ] X18 Pregled mk/sl prevoda izvornog govornika | 1 | Č | potpisan pregled
- [~] X19 Automatsko trošenje paketa pri rezervaciji (otvoreno iz spec 003 T-09) | 2 | K | paket se troši pri potvrdi termina
  - Stanje (grana competitive-parity-code): gotovo u kodu (migracija 000072): rezervacija termina iz paketa pri zakazivanju, povrat pri otkazivanju, `settle` pri naplati; no-show ne vraća.

## P2

- [ ] X20 Z6 Play Console, keystore, zatvoreno testiranje | 2 + 14 kal. | Č | AAB potpisan, testeri uključeni
- [~] X21 Mobilna aplikacija (Flutter) ili jači PWA | 15-20 | K | prijava, rezervacija, podsjetnici na uređaju
  - Stanje (grana competitive-parity-code): backend gotov (staff API: potvrda, otkaz, blokade, push token iza `MOBILE_PUSH_ENABLED`); Flutter aplikacija u `mobile/` (vidi `mobile/README.md` za verifikaciju). Ostaje Play/keystore (Č).
- [~] X22 Google Reserve i Meta Book dugme | 5-8 | K + T | dugme vodi u tok rezervacije
  - Stanje (grana competitive-parity-code): dokumentovan adapter `docs/integrations/RESERVE-ADAPTERS.md`; bez koda (treće strane).
- [~] X23 Naplata pretplate (recurring) | 5-7 | K + T | pretplata se obnavlja, neuspjela naplata prelazi u grace/free
  - Stanje (grana competitive-parity-code): kod gotov iza `SUBSCRIPTION_BILLING_DRIVER` (migracija 000076, Stripe adapter, idempotentan webhook, plan samo iz potvrđenog callbacka); nije probano naspram živog Stripe naloga; Monri recurring nije implementiran (treća strana).
- [~] X24 Segmentirane usluge (T-04, jak model) | 6-8 | K | jedna rezervacija, više segmenata s resursima
  - Stanje: ADR `docs/architecture/adr/T-0001-passive-phases-variants-group-multiresource.md`. Grana close-code-tasks: implementiran KORAK 2 (`services.resource_quantity`, engine + `ResourceReserver`, race test, migracija 000093); ostaju varijante, pasivne faze i grupni termini sa konkretnim planom u ADR-u (rizik booking transakcije).
- [x] X25 Marketplace SEO (imenik, structured data, sitemap) | 3-5 | K | indeksirani profili (close-code-tasks: JSON-LD `LocalBusiness`, test sitemapa/robots, filter djelatnosti u imeniku, OG slika po jeziku (kod; slike su dizajnerski asset); stvarno indeksiranje je izvan koda)
- [ ] X26 Z8 Zajednički Billing/Fiscalization paket (tek kad prva jurisdikcija ide u produkciju) | 3-5 | K | ispravke bez cherry-picka

## Prenos iz dental-saas (grana port-from-dental)

Matrica funkcija: [`docs/product/PORT-FROM-DENTAL.md`](../../../docs/product/PORT-FROM-DENTAL.md). Svaka kartica ima scenarij, pravilo
autorizacije, model podataka, audit događaj i acceptance test (Ustav §8); tenant tabele imaju RLS + fixture + tenant-isolation test.

- [x] X27 Listener `SelectActiveOrganizationOnLogin` se izvršavao dvaput | 0,25 | K | `ListenerRegistrationTest`
- [x] X28 Brisanje naloga (klijent, osoblje, vlasnik) + izvoz vlasnika: javna stranica, potpisan jednokratan link (POST), grace period, anonimizacija, blokade | 4 | K | `AccountDeletionTest`, `DataExportTest` (migracija 000080); rokovi i granice brisanja NEPOTVRĐENI (advokat)
- [x] X29 Marketinski pristanak (zasebna tabela, RLS, opoziv, audit, verzija) + rođendanske i recall poruke samo uz pristanak | 3 | K | `MarketingConsentTest`, RLS fixture (000081); tekst pristanka čeka advokata; portal/booking forma za samostalno davanje pristanka NIJE građena
- [x] X30 TOTP za osoblje, recovery kodovi, politika za vlasnika | 2 | K | `StaffTotpTest`, `StaffMfaTest` (000082, T-0002)
- [x] X31 API ključevi po biznisu + `openapi.yaml` + `/api-docs` + test usklađenosti ruta | 4 | K | `ApiKeyTest`, `OpenApiContractTest`, `ApiDocsPageTest` (000083, T-0003); ugovor ne opisuje oblike odgovora, samo operacije i parametre
- [x] X32 Retention review/report i admin pregled | 1 | K | `DocumentRetentionReviewTest`, `DocumentRetentionReportTest`; rokovi NEPOTVRĐENI
- [x] X33 Obavijest o neovjerenoj fiskalizaciji, runbook povrede podataka, `deploy:check` dopune | 1 | K | `PracticeFiscalNoticeTest`, `DeployCheckTest`
- [x] X34 Klijent samostalno daje/opoziva marketinski pristanak u portalu i na formi za zakazivanje (traži cross-tenant politike nad `marketing_consents`) | 2 | K | tenant A/B test pod ne-privilegovanom ulogom (migracija 000090; `PatientSelfServiceRlsTest`, `BookingMarketingConsentTest`; tekst pristanka čeka advokata)
- [~] X35 TOTP na klijentskom/mobilnom login putu (danas ostaje e-mail kod) i WebAuthn | 2 | K | ADR `T-0005`: odgođeno (nema ekrana za upis TOTP-a klijenta; TOTP bez vezanog izazova zaobilazi lozinku), siguran dizajn opisan; WebAuthn ne (odluka vlasnika proizvoda)

## Zatvaranje kodnih zadataka (grana close-code-tasks)

Lista sa razlogom za sve što traži čovjeka ili treću stranu: [`docs/CLOSE-CODE-TASKS.md`](../../../docs/CLOSE-CODE-TASKS.md).

- [x] X36 `db/schema.sql` se primjenjuje na čistu bazu (FK redoslijed, migracija 000072) + `SchemaDriftTest` koji simulira CI job `database` | 0,5 | K | test pada na starom, prolazi na novom fajlu
- [x] X37 Portal: klijent vidi avanse i pakete (read-only RLS), `appointments` u portalu rade pod produkcijskom ulogom (000090) | 1,5 | K | `PatientSelfServiceRlsTest`
- [x] X38 RLS pod ne-privilegovanom ulogom za nove tokove (odjava, brisanje naloga, API ključ) + javni imenik/profil recenzije (000094) | 1 | K | `NewFlowsRestrictedRoleTest`, `PublicReviewsRestrictedRoleTest`
- [x] X39 Anonimizacija: poruke u prepisci, recenzije i zahtjevi za prijavu (po pravilu, ne brisanje) | 1 | K | `NewFlowsRestrictedRoleTest`
- [x] X40 WhatsApp recall: odjava preko potpisane stranice, odobreni šablon nepromijenjen | 0,5 | K | `MarketingConsentTest`
- [ ] X41 WhatsApp odgovor "STOP" kao odjava | 1 | K + T | traži dolazni Meta webhook i verifikaciju (treća strana)
- [ ] X42 `TrustSignalsService`/`ClosureImpactAnalyzer` pod produkcijskom ulogom (čitaju `appointments` bez konteksta) | 1 | K | test pod ograničenom ulogom; vidi `CLOSE-CODE-TASKS.md` "Poznato i nije ispravljeno"

