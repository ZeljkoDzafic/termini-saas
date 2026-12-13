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
- [~] X08 Vizuelni pregled javnog sajta i panela u pregledniku (svijetlo/tamno, indigo + koral) | 0,5 | Č/K | snimci ekrana, kontrast AA. KOD: 24 headless Chrome snimka (javna stranica, rezervacija stola, zakazivanje, panel sala/kalendar/postavke; 1280/360, svijetlo/tamno) u `marketing/screenshots/`, bez horizontalnog preliva; ispravljen redoslijed oznaka stolova (S2 prije S10). Ostaje (Č): ljudska ocjena kontrasta AA i dizajna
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
- [x] X19 Automatsko trošenje paketa pri rezervaciji (otvoreno iz spec 003 T-09) | 2 | K | paket se troši pri potvrdi termina
  - Stanje (grana competitive-parity-code): gotovo u kodu (migracija 000072): rezervacija termina iz paketa pri zakazivanju, povrat pri otkazivanju, `settle` pri naplati; no-show ne vraća.

## P2

- [ ] X20 Z6 Play Console, keystore, zatvoreno testiranje | 2 + 14 kal. | Č | AAB potpisan, testeri uključeni
- [~] X21 Mobilna aplikacija (Flutter) ili jači PWA | 15-20 | K | prijava, rezervacija, podsjetnici na uređaju
  - Stanje (grana competitive-parity-code): backend gotov (staff API: potvrda, otkaz, blokade, push token iza `MOBILE_PUSH_ENABLED`); Flutter aplikacija u `mobile/` (vidi `mobile/README.md` za verifikaciju). Ostaje Play/keystore (Č).
- [~] X22 Google Reserve i Meta Book dugme | 5-8 | K + T | dugme vodi u tok rezervacije
  - Stanje (grana competitive-parity-code): dokumentovan adapter `docs/integrations/RESERVE-ADAPTERS.md`; bez koda (treće strane).
- [~] X23 Naplata pretplate (recurring) | 5-7 | K + T | pretplata se obnavlja, neuspjela naplata prelazi u grace/free
  - Stanje (grana competitive-parity-code): kod gotov iza `SUBSCRIPTION_BILLING_DRIVER` (migracija 000076, Stripe adapter, idempotentan webhook, plan samo iz potvrđenog callbacka); nije probano naspram živog Stripe naloga; Monri recurring nije implementiran (treća strana).
- [x] X24 Segmentirane usluge (T-04, jak model) | 6-8 | K | jedna rezervacija, više segmenata s resursima
  - Stanje 2026-12-11 (grana feat/remaining-code-tasks): implementirani koraci 1, 3 i 4 (varijante 000095, pasivne faze 000096, grupni termini 000097) uz korak 2; ostatak je u ADR dopuni (race testovi sa dvije konekcije, polaznici u panelu, presetovi). Raniji status:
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
- [x] X41 WhatsApp odgovor "STOP" kao odjava | 1 | K + T | kod gotov (`WhatsAppWebhookController`, `WhatsAppStopHandler`, test pod ograničenom ulogom); produkcijska provjera traži Meta app i webhook pretplatu (treća strana, X03)
- [x] X42 `TrustSignalsService`/`ClosureImpactAnalyzer` pod produkcijskom ulogom (čitaju `appointments` bez konteksta) | 1 | K | test pod ograničenom ulogom; vidi `CLOSE-CODE-TASKS.md` "Poznato i nije ispravljeno"


## Razvrstavanje preostalog (2026-12-11, grana feat/remaining-code-tasks)

Ovo je preporuka za ljudski pregled, ne konačan zaključak. Legenda: ODLUKA = vlasnik proizvoda/biznisa, PODEŠAVANJE = nalog, infrastruktura ili ručni rad, TREĆA STRANA = provajder/advokat/serviser/odobrenje, KOD = izvodljivo u repou ali nije urađeno.

| Zadatak | Razvrstavanje | Napomena |
|---|---|---|
| X01 CI / GitHub Billing | PODEŠAVANJE | račun i naplata; CI nije pokretan |
| X02 Coolify, TLS, backup/restore, uptime, Sentry | PODEŠAVANJE | infrastruktura |
| X03 zahtjevi Viber/WhatsApp/Apple/Play/Google/e-mail/Infobip | TREĆA STRANA | uključuje Meta app za WhatsApp webhook (X41) |
| X04 advokat, DPA, `LEGAL_REVIEWED` | TREĆA STRANA | tekstovi pristanka, rokovi čuvanja i brisanja |
| X08, X18, O04 vizuelni pregled i prevodi | PODEŠAVANJE | izvorni govornik / pregled u pregledniku |
| X11 pilot s 10 biznisa | ODLUKA + PODEŠAVANJE | |
| X12 memo o fiskalizaciji, X13 prva jurisdikcija | TREĆA STRANA | poreski savjetnik i serviser; fail-closed ostaje |
| X14 provizije | ODLUKA | formula osnove; kod gotov |
| X15 saglasnosti | TREĆA STRANA | tekst saglasnosti (advokat); kod gotov |
| X16 Monri povrat, X23 recurring Monri | TREĆA STRANA | API dokumentacija i sandbox; Stripe adapter nije proban na živom nalogu |
| X17 podsjetnici u produkciji | TREĆA STRANA | ugovoren kanal i odobreni šabloni |
| X20 Play Console, keystore | PODEŠAVANJE | |
| X21 / T503 / D06 / P4-05 Flutter klijentska aplikacija, T504 klijentski push | KOD (veliko) | nije urađeno; backend za osoblje postoji, treba uređaje i Play/App Store naloge za objavu |
| X22 Google Reserve, Meta Book | TREĆA STRANA | odobrenja; adapter dokumentovan |
| X26 zajednički Billing/Fiscalization paket | ODLUKA | čeka prvu jurisdikciju |
| E01-E03, P1-03..P1-05, P2-01, P2-02 produkcija, domen, e-mail, pravni tekstovi | PODEŠAVANJE / TREĆA STRANA | |
| O09 OG slike po jeziku | PODEŠAVANJE | dizajnerski asset |
| `multi_resource_booking`, `passive_phases`, `group_sessions` u `supported_capabilities` | ODLUKA + KOD | značenje "za dvoje" i podaci o fazama/kapacitetu u presetima |
| Varijante: parametar u javnom API-ju, cijena na računu, upitnik vezan za uslugu | KOD | nije urađeno |
| Pasivne faze: race test sa dvije konekcije, prikaz segmenata u kalendaru | KOD | nije urađeno |
| Grupni termini: polaznici u panelu, podsjetnici/računi/lista čekanja po polazniku, race test kapaciteta | KOD | nije urađeno |
| Tabele bez RLS (`docs/product/RLS-COVERAGE.md`): sve uvedene u 000307; anonimizacija dokumenata, suženje kolona `public_reviewed_read` | KOD + pregled sigurnosti | provjera na stagingu traži PODEŠAVANJE |
| X35 TOTP na klijentskom putu | ODLUKA | ADR T-0005 |
| O02 terminologija klijent u svim labelama | KOD (postepeno) | |
| B03 zbirna stranica Postavke biznisa | KOD | postavke su raspoređene (Lokacije, Javni profil, CRM, Plan i potrošnja) |
| T602 detaljni izvještaji, uloge/policy audit | KOD | izvještaji sa CSV postoje; matrica uloga nije auditovana |

## Završni val (2026-12-12, grana feat/final-wave)

Stanje je preporuka za ljudski pregled; CI, Flutter i staging nisu pokretani. Tabela ispod dopunjuje "Razvrstavanje preostalog" (gore).

| Zadatak | Stanje | Napomena |
|---|---|---|
| Restoran: crtež sale, smjene preko ponoći, spajanje gostiju (iza flaga), test pod ograničenom ulogom | KOD, urađeno | spec 006 O02/O03 |
| Varijante: cijena na računu, `variant_id` u javnom JSON API-ju i widgetu | KOD, već u `main` | `VariantPublicApiAndInvoiceTest`; ostaje upitnik vezan za uslugu (nije traženo) |
| Pasivne faze: prikaz segmenata u kalendaru | KOD, već u `main` | `Calendar` crta faze; faze u presetu `salon` dodane u ovom valu |
| Grupni termini: polaznici u panelu, podsjetnici polaznicima | KOD, već u `main` | `GroupSessionPanelAndRemindersTest` |
| Grupni termini: lista čekanja po polazniku, gost bez prijave | KOD, urađeno | `GroupSessionGuestAndWaitlistTest`; gost sa depozitom ostaje zahtjev koji potvrđuje osoblje (plaćanje depozita traži nalog) |
| Ponavljajući termini (serije) | KOD, urađeno | `AppointmentSeriesTest`, migracija 000303; samo sedmično i svake druge sedmice, najviše 52; izmjena cijele serije: `AppointmentSeriesService::moveFrom` + akcija u panelu (sve ili ništa), testirano; depozit za gosta bez naloga na grupnoj usluzi je ODLUKA (gost nikad ne dobija automatsku potvrdu; plaćanje bez naloga traži odluku o verifikaciji kontakta i držanju mjesta) |
| Tabele bez RLS | KOD, djelimično | `document_links` dobija RLS (000304); ostalih 19 razvrstano u `docs/product/RLS-COVERAGE.md` sa razlogom i uslovom (JAVNO/PLATFORMA/PORTAL/KORISNIK/QUEUE) |
| O02 terminologija klijent | KOD, urađeno | `pacijent` ostaje samo kao opcioni termin za zdravstvene presete |
| B03 zbirna stranica Postavke | KOD, već u `main` | `BusinessSettings`, `BusinessSettingsPageTest` |
| C02 zadani način potvrde na nivou biznisa | KOD, već u `main` | `crm_settings.default_booking_mode`, `DefaultBookingModeTest` |
| T602 detaljni izvještaji | KOD, već u `main` (CSV + razrada po usluzi/osoblju) | `PracticeReportsTest`; matrica uloga auditovana u `RolePolicyMatrixTest` |
| WhatsApp u kaskadi podsjetnika | KOD, već u `main` | `ChannelCascade::DEFAULT_ORDER = telegram, viber, whatsapp, sms`; slanje traži ugovoren kanal i odobrene šablone (TREĆA STRANA, X03/X17) |
| "Reserve with Google" / Meta Book | TREĆA STRANA, odluka: ne radi se u kodu | traži ugovor i odobrenje treće strane; jedini dio bez treće strane (link "Rezerviši" sa atribucijom izvora u profilu biznisa) već radi. Adapter i obrazloženje: `docs/integrations/RESERVE-ADAPTERS.md` |
| `multi_resource_booking` u presetima, upitnik vezan za uslugu | ODLUKA | značenje "za dvoje" |


## Audit i zatvaranje (2026-12-13, grana feat/finish-all)

Pregled svih `[~]` i `[ ]` stavki (001, 003, 004, 005, 006 tasks.md, `docs/RELEASE-CHECKLIST.md` A i C, `NA-VAMA-2026-12.md`). Razvrstavanje je preporuka za ljudski pregled; Flutter, CI i staging nisu pokretani (nema Flutter SDK slike u lokalnom Dockeru).
Oznake: (a) kod, (b) odluka vlasnika, (c) podešavanje, (d) treća strana/regulatorno, (e) već urađeno (oznaka je bila zastarjela).

| Stavka | Razvrstano | Dokaz / razlog |
|---|---|---|
| T602, "Izvještaji (osnovno)", "Detaljni izvještaji + export" (001) | (e) | `Filament/Practice/Pages/Reports.php`, `PracticeReport`, `AppointmentBreakdownReport`, `PracticeReportsTest` (CSV prihoda i raščlambe po usluzi/osoblju/lokaciji) |
| "Role/policy hardening po ulozi" (001) | (e) | `tests/Feature/Authorization/role-matrix.json` + `RolePolicyMatrixTest`, `AccessEvaluatorTest` |
| "Settings UI za organizaciju" (001), B03 (003) | (e) | `BusinessSettings` + `BusinessSettingsPageTest`; timezone i pravila na Lokaciji, branding na Javnom profilu |
| C04 (003) | (e) | widget `routes/public/widget.php` + `BookingWidgetTest`; sve API rute su u ugovoru (`OpenApiContractTest`) |
| P1-02 demo seeder | (e) | `DemoSeeder` (već označeno `[x]`; Release checklist A je imao zastarjelu oznaku) |
| `DeployCheck::RLS_TABLES` "ima samo 3 tabele" (Release checklist A) | (e) | 60+ tabela u `DeployCheck::RLS_TABLES`; `CrossTenantRlsTest` |
| Komanda `platform-admin:create` (Release checklist B) | (a), urađeno | `Console/Commands/CreatePlatformAdmin.php`, `CreatePlatformAdminCommandTest`; lozinka samo skriveni unos |
| RLS `subscriptions`, `sponsored_campaigns` | (a), urađeno | migracija 000306, `SubscriptionsAndCampaignsRlsTest` (pod ograničenom ulogom) |
| RLS `provider_engagements` | (a), urađeno | migracija 000307: `public_listed_read` (objavljena lokacija), istek licenci, ICS i `TrustSignalsService` kroz sistemski kontekst, `EntitlementService` u kontekstu biznisa; `RemainingTablesRlsTest` (ograničena rola); provjera na stagingu traži (c) |
| RLS `practice_relationships`, `invoices`, `payments` | (a), urađeno | migracija 000307: `patient_own_read` (samo SELECT) i `OnlinePaymentService::settle` otkriva biznis jednim uskim lookup-om po referenci (sistemski kontekst) pa radi u kontekstu biznisa; `RemainingTablesRlsTest` |
| RLS `organization_memberships` | (a), urađeno | migracija 000307: `user_own_read` po `termini.user_id` (`CrossTenantAccess::forUser`) za prijavu, panel, API osoblja i provjeru članstva; `RemainingTablesRlsTest` |
| RLS `notification_log` | (a), urađeno | migracija 000307: pisci i dedup u kontekstu biznisa, `DeliveryReceiptRecorder`/`SystemStatus` kao platforma, `licenses:notify-expiring` po biznisu; `RemainingTablesRlsTest` |
| T302/X03/X17 produkcijski kanali i šabloni | (d) | Viber/WhatsApp/Telegram/Infobip nalozi i šabloni |
| X16 Monri povrat, X23 Monri recurring | (d) | adapteri čekaju potvrđenu API dokumentaciju; Stripe recurring nije proban naspram živog naloga |
| X22 Google Reserve / Meta Book | (d) | traži partnerski ugovor/feed odobrenje; adapter opisan u `docs/integrations/RESERVE-ADAPTERS.md` |
| T503/T504/X21/D06/P4-05 Flutter: klijentski push, ekrani (restoran, serije) | (a) ostaje, nije rađeno | nema Flutter SDK slike (`ghcr.io/cirruslabs/flutter`) u lokalnom Dockeru pa bez `flutter analyze/test` nije provjerljivo; Play/keystore je (c) |
| `multi_resource_booking` u `supported_capabilities` (X24) | (b) | značenje "dva osoblja" ili "dvije sobe" za `massage_spa` (ADR T-0001, `docs/CLOSE-CODE-TASKS.md`) |
| D02 upitnik vezan za uslugu | (b) | nije traženo (`preset_forms` pokriva upitnik po djelatnosti) |
| X14 formula osnove provizije | (b) | pregled sa vlasnikom |
| X15 tekstovi saglasnosti, A06 pravni tekstovi, E03, X04 | (d) | advokat |
| X35 TOTP klijent/mobilni, WebAuthn | (b) | ADR T-0005; WebAuthn odluka vlasnika proizvoda |
| O04/X18/spec 006 O01 prevodi hr/sl/mk | (d) | pregled izvornih govornika |
| O09 OG slike po jeziku | (c) | dizajnerski asset; kod `OgImage` gotov |
| A01, A06 (CI), X01, X02, X11, E01, E02, P1-03/04, P2-01/02, Sentry/backup | (c) | GitHub Billing/CI, Coolify, DNS, SMTP, backup restore drill, pilot |
| X12/X13/X26 fiskalizacija | (d) | memo poreskog savjetnika po jurisdikciji; ne izmišljati pravila |
| Non-root korisnik u produkcijskoj slici, stvarni Docker build na čistom hostu | (c) | nije provjerljivo bez build-a produkcijske slike (FrankenPHP); poznato ograničenje |
