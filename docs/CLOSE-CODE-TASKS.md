# Zatvaranje kodnih zadataka (2026-12-10, grana `feature/close-code-tasks`)

Ovo je preporuka za ljudski pregled, ne konačan zaključak. Lista svih otvorenih ili djelimičnih zadataka iz
`.specify/specs/004-competitive-parity/tasks.md`, `.specify/specs/005-business-presets/tasks.md` i
`docs/product/PORT-FROM-DENTAL.md` ("Šta ostaje"), razdvojena na ono što je kodno izvodljivo (urađeno u ovoj grani)
i ono što traži čovjeka ili treću stranu. Radilo se na sintetičkim podacima, bez CI-ja, bez uređaja i bez živih
integracija. Pravne tvrdnje (tekstovi pristanka, rokovi čuvanja i brisanja, DPA) NISU potvrđene i traže advokata.

Legenda: K = kod, Č = čovjek (vlasnik/ops/dizajn), T = treća strana.

## Zatvoreno u kodu

| ID | Šta je urađeno | Migracija | Testovi |
|---|---|---|---|
| Schema drift (CI job `database`) | `db/schema.sql` se nije mogao primijeniti na čistu bazu (`relation "client_packages" does not exist`, FK `appointments.client_package_id` iz 000072 stajao prije tabele). FK se sada dodaje poslije `CREATE TABLE client_packages`. Dodan `SchemaDriftTest` koji lokalno simulira CI job: primjenjuje `schema.sql` na praznu bazu i poredi tabele, kolone, ograničenja, indekse (bez imena) i RLS politike sa migriranom bazom. Napomena: `schema.sql` NIJE regenerisan iz `pg_dump`-a nego ispravljen na mjestu, jer `pg_dump` bi izbrisao komentare i sekcije (dokument je pregledni snapshot, ADR-0013); ispravnost provjerava upravo taj test (pada na starom fajlu, prolazi na novom). | - | `SchemaDriftTest` |
| X34 | Klijent sam daje i povlači marketinški pristanak (rođendan, ponovni termin) u portalu (tab "Poruke i obavijesti") i na formi za zakazivanje (neobavezna, nikad unaprijed označena kućica; izvor `online_booking`). Cross-tenant politike `patient_own_read/insert/update` nad `marketing_consents` (INSERT samo izvor `patient_portal`/`online_booking`, ne već opozvan red, samo kod biznisa sa aktivnim odnosom u `practice_relationships`; bez DELETE). Izvedena zastavica `marketing_opt_in` se usklađuje u kontekstu biznisa. Tumačenje zadatka: "dijeli pristanke" je shvaćeno kao pregled/davanje/opoziv marketinških pristanaka; dijeljenje historije sa biznisom (`consent_grants`) već postoji u tabu "Saglasnosti". | 000090 | `PatientSelfServiceRlsTest`, `BookingMarketingConsentTest` |
| RLS portal | `appointments` (portal, otkaz, ICS) su pod RLS-om biznisa; portal ih je čitao sa `withoutTenantScope()` i pod produkcijskom ulogom dobijao 0 redova (isti nalaz kao dental `PatientAppointmentReader`). Sada ide kroz `CrossTenantAccess::forPatient` + politika `patient_own_read`. `reviews` i `waitlist_entries` su već imali politike (000070) i svoje tokove u kontekstu biznisa, pa nije bilo potrebe za dodatnim. | 000090 | `PatientSelfServiceRlsTest` |
| RLS novi tokovi | Pod ne-privilegovanom DB ulogom (`RestrictedDatabaseRole`, obrazac iz dental-saas `docs/TESTING.md`) provjereni: javna odjava iz marketinga, brisanje naloga klijenta i vlasnika, API ključ (uključujući ključ sa tuđim `organization_id`). Svi su radili, bez izmjena koda. Usput je pronađen i ispravljen JAVNI nalaz: ocjene i lista recenzija u imeniku/profilu su pod produkcijskom ulogom bile prazne (upit veže objavljenu recenziju sa `appointments` bez tenant konteksta). Politika `public_reviewed_read`. | 000094 | `NewFlowsRestrictedRoleTest`, `PublicReviewsRestrictedRoleTest` |
| X-avansi/paketi | Klijent vidi avanse (depozite termina) i pakete sa historijom korištenja u portalu (tab "Paketi i avansi"). RLS izlaganje finansijskih podataka klijentskoj ulozi: samo vlastiti redovi i samo SELECT (`appointments`, `client_packages`, `package_redemptions`, `appointment_deposits`); test dokazuje da UPDATE/DELETE/INSERT ne prolaze i da se tuđi redovi ne vide. Računi (`invoices`) i uplate nisu izloženi. | 000090 | `PatientSelfServiceRlsTest` |
| Anonimizacija | Uz dosadašnje, poruke u prepisci (tekst se zamjenjuje oznakom, ostaju smjer/vrijeme/razgovor), naslovi razgovora, komentari recenzija (ocjena i odgovor biznisa ostaju) i lični podaci u zahtjevima za prijavu (ime, datum rođenja, kontakt, upitnik) se anonimizuju po pravilu, ne brišu; brišu se i tokeni za opt-in kanala. Provjereno pod restriktivnom ulogom, kod dva biznisa, uz dokaz da se tuđi sadržaj ne dira. | - | `NewFlowsRestrictedRoleTest` |
| WhatsApp recall | Odobreni šablon ima samo {{1}} biznis i {{2}} link i nema mjesta za odjavu. Šablon se NE mijenja: parametar {{2}} nosi potpisanu stranicu za odjavu koja nudi i zakazivanje, pa jedan link služi za oba ishoda. Tekstualni kanali zadržavaju eksplicitnu liniju za odjavu. Odgovor "STOP" nije građen (traži dolazni WhatsApp webhook, vidi niže). | - | `MarketingConsentTest` |
| X24 / O03 (korak 2 ADR T-0001) | `services.resource_quantity`: usluga može zauzeti N RAZLIČITIH primarnih resursa odjednom. Engine nudi slot samo kad je slobodno bar N resursa (pokrivenost u najmanje k skupova), a `ResourceReserver` (zajednički za potvrdu, hold i pomjeranje, ranije tri kopije petlje) bira N resursa deterministički unutar booking transakcije; `EXCLUDE` constraint ostaje jedina garancija, rezervacija je sve-ili-ništa, deadlock (40P01) se mapira u `SlotNoLongerAvailable`. Race test sa stvarno odvojenom konekcijom. `multi_resource_booking` NIJE dodan u `supported_capabilities` (vidi niže). Koraci 1, 3 i 4 ostaju, sa konkretnim planom u ADR-u. | 000093 | `MultiResourceBookingTest`, `MultiResourceConcurrencyTest` |
| O01 / X15 | Forma prvog dolaska iz `preset_forms` je i dalje dostupna kroz QR; sada je potpisan link na nju i na potvrdi online zakazivanja kad biznis ima formu. Uklonjeno 6 neupotrebljivih `ui.intake_*` ključeva (dental ostaci). | - | `BookingMarketingConsentTest`, `IntakeFormTest` |
| X07 | Dental ostaci u javnom dijelu očišćeni (provjera: lang, view-ovi, config). Interni nazivi (`team_role_dental_*`, `portal_scope_dental_history`) ostaju namjerno (AGENTS.md; korisniku se prikazuje neutralan tekst). | - | postojeći paritet testovi |
| Boja usluge | `services.color` (#RRGGBB, opciono), birač boje na formi usluge, tačka u boji na terminu u kalendaru. Ne utiče na dostupnost. | 000092 | `PracticeCalendarPageTest`, `PracticeServiceCatalogResourceTest` |
| Filter djelatnosti | `organizations.activity_keys` (ključevi VGRAĐENIH preseta; custom se ne upisuje), održava ga `PresetApplier`, backfill po biznisu pod RLS-om; filter u imeniku (`PracticeSearchQuery::$activity`, `DirectoryCache`). | 000091 | `ActivityFilterTest` |
| OG slika po jeziku | `OgImage::url()` bira `og-nadjitermin-<jezik>.png` ako postoji, inače zadanu. Same slike su dizajnerski asset (nema ih). | - | `OgImageTest` |
| X25 Marketplace SEO | JSON-LD `LocalBusiness` na javnom profilu (samo iz javne projekcije, bez osoblja/klijenata/teksta recenzija), sitemap i robots pokriveni testom. | - | `PracticeProfilePageTest` |

## Odluke bez koda (ADR)

| ID | Odluka | Razlog |
|---|---|---|
| X35 TOTP na klijentskom/mobilnom login putu | ADR `T-0005`: odgođeno; WebAuthn ne. | Klijent nema ekran za upis TOTP-a (upis je u Filament panelu osoblja), pa bi prihvatanje TOTP-a na tom putu dostiglo samo osoblje koje se već štiti e-mail kodom; a bez vezanog izazova (challenge) bi TOTP kod zaobišao lozinku. Konkretan siguran dizajn je u ADR-u. |
| T-0001 koraci 1, 3, 4 | ADR `T-0001` dopunjen konkretnim planom migracije (varijante usluge, pasivne faze, grupni termini). | Mijenjaju dostupnost po segmentima, `blockedWindowFor`, kalendar i model "termin = jedan klijent"; traže zasebne PR-ove i pregled jakog modela. |

## Traži čovjeka ili treću stranu (nije kodno izvodljivo)

| ID | Zašto |
|---|---|
| X01 CI / GitHub Billing | Račun i naplata (Č); CI nije pokretan, svi testovi su lokalni. |
| X02 Produkcija (Coolify, TLS, backup/restore, uptime, Sentry) | Infrastruktura i nalozi (Č). `deploy:check` i runbook postoje. |
| X03 Zahtjevi (Viber, WhatsApp, Apple/Play, Google OAuth, e-mail, Infobip) | Nalozi i odobrenja trećih strana. |
| X04 Pravni tekstovi, DPA, `LEGAL_REVIEWED` | Advokat; uključuje tekst marketinškog pristanka (`birthday-v1`, `recall-v1`), grace period i granice brisanja, rokove čuvanja, obavezu prijave povrede. |
| X08 / O04 Vizuelni pregled i prevodi mk/sl/hr | Ljudski pregled (nije snimljen headless screenshot ni jedne nove stranice). |
| X12, X13 Fiskalizacija | Memo poreskog savjetnika i serviser (T); fail-closed ostaje. |
| X14 Provizije | Potvrda formule osnove sa vlasnikom (kod je gotov). |
| X16 Monri povrat | Adapteri namjerno bacaju dok API dokumentacija nije potvrđena (T). |
| X17 Podsjetnici u produkciji | Ugovoren kanal (Viber/Telegram/SMS) i odobreni šabloni (T); kod i limiti postoje. WhatsApp "STOP" odgovor traži dolazni Meta webhook i verifikaciju (T). |
| X18 Pregled prevoda | Izvorni govornik (Č). Novi tekstovi (`portal_self`, `marketing`) su mašinski/AI prevodi, nepregledani; sr-Cyrl je transliteracija iz sr. |
| X20, X21 Play, keystore, Flutter na uređaju | Nalozi i uređaji; Flutter nije građen ni pokrenut u ovoj grani. |
| X22 Google Reserve / Meta Book | Odobrenja trećih strana (adapter dokumentovan). |
| X23 Recurring naplata | Živi Stripe nalog; Monri recurring nije implementiran (T). |
| X26 Zajednički Billing/Fiscalization paket | Čeka prvu fiskalnu jurisdikciju u produkciji. |
| OG slike po jeziku | Dizajnerski asset (Č). |
| `multi_resource_booking` u `supported_capabilities` | Odluka proizvoda: preset `massage_spa` (soba za dvoje) traži značenje ("dva osoblja" ili "dvije sobe") koje `resource_quantity` samo djelimično pokriva; uključenje bi počelo kreirati stavke preseta. |
| Provjera RLS-a na stagingu | Svi RLS testovi su pod ulogom koja se pravi u transakciji lokalnog Postgres 17; stvarnu produkcijsku ulogu i `deploy:check` treba provjeriti na stagingu. |

## Poznato i NIJE ispravljeno (nalazi)

- `TrustSignalsService` (broj završenih termina na profilu osoblja) i `ClosureImpactAnalyzer` čitaju `appointments` bez tenant konteksta i pod produkcijskom ulogom bi vraćali 0; `public_reviewed_read` pokriva samo termine sa objavljenom recenzijom. Treba zasebna politika ili prelazak na kontekst biznisa.
- Tabele bez RLS (`docs/product/RLS-COVERAGE.md`) ostaju otvoren dug.
- Dokumenti (datoteke) i evidencija obavijesti (`notification_log`) nisu obuhvaćeni anonimizacijom.
- `public_reviewed_read` ne može suziti kolone: za termine sa objavljenom recenzijom je cijeli red čitljiv bez konteksta (aplikacija čita samo `location_id`/`provider_id`). Treba pregled sigurnosti.

## Šta nije verifikovano

- CI nije pokretan; verifikacija je lokalna (Docker, PHP 8.4, PostgreSQL 17).
- Flutter, mobilna aplikacija, push i prave integracije (Stripe, Monri, Meta, Viber) nisu dirani ni pokretani.
- Vizuelni pregled novih tabova portala, polja boje, filtera i kućice za pristanak nije rađen.
- Prevodi novih tekstova nisu pregledani od izvornih govornika.
