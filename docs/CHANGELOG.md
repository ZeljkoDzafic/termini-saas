# Changelog

## 2026-12-14 (grana feat/fiscal-payments, nije spojeno)

- Naplata pretplate: `PAYMENTS_DRIVER` (zadano `manual`), `ManualSubscriptionGateway` (fail-closed), interni model `subscription_payments` (migracija 000309, FORCE RLS), `SubscriptionPaymentService` (ručna potvrda platform admina, audit), događaj `payment.confirmed`, resurs "Uplate pretplate", komanda `subscription-payments:remind`. Postojeći Stripe/Monri/fake sloj i `subscription_events` nepromijenjeni. Vidi `docs/PAYMENTS.md`.

- Fiskalizacija RS preko OFS ESIR API-ja prenesena iz pilota (dental-saas, `feat/fiscal-ofs-rs`), isključena zadano, neprovjerena na uređaju: `app/Support/Fiscal/*`, outbox `fiscal_outbox`, `fiscal_receipts`, `fiscal_settings`, `fiscal_item_codes`, `invoice_lines` (migracija 000308, FORCE RLS), komande `fiscal:process` i `fiscal:reconcile`, stranica Fiskalizacija u Practice i Platform panelu. Avansi (depozit, bon, paket) su isključeni iz toka (`FiscalAdvanceGuard`) [PROVJERA]. Vidi `docs/FISCALIZATION-RS-OFS.md`, ADR T-0008.

## 2026-12-13 (grana feat/last-code, nije spojeno)

Zadnji kodni zadaci; CI, Flutter i staging nisu pokretani. Pregled: `docs/product/RLS-COVERAGE.md`.

- RLS za `provider_engagements`, `practice_relationships`, `invoices`, `payments`, `organization_memberships` i `notification_log` (000307): `tenant_isolation` + `platform_admin_access`, uske SELECT politike (`public_listed_read` za angazmane na objavljenoj lokaciji, `patient_own_read` za klijentske odnose, račune i uplate, `user_own_read` po novoj varijabli `termini.user_id`). `DeployCheck::SCOPE_ONLY_TABLES` je prazna.
- `CrossTenantAccess::forUser`; čitaoci članstava (prijava, panel, API osoblja, `TenantMembershipChecker`), webhook uplate (lookup po referenci pa kontekst biznisa), izvještaj o dostavi, istek licenci, ICS feed, `TrustSignalsService` i brojanje plana prebačeni u kontekst biznisa ili sistemski kontekst.
- `RemainingTablesRlsTest` (pod ograničenom ulogom), fixture `OrganizationMembership` u `TenantOwnedRowFactory`.

## 2026-12-12 (grana feat/final-wave, nije spojeno)

Završni val kodnih zadataka; CI, Flutter i staging nisu pokretani. Pregled stanja: `.specify/specs/004-competitive-parity/tasks.md` (sekcija "Završni val").

- Restoran (spec 006 O02/O03): crtež sale po koordinatama (prevlačenje u postavkama, plan u pregledu sale), smjene preko ponoći (000301), spajanje gostiju po telefonu/e-mailu uz pristanak iza flaga (000302, slijepi indeks, RLS), javni tokovi provjereni pod ograničenom DB ulogom.
- Ponavljajući termini (serije): sedmično ili svake druge sedmice, najviše 52, izuzeti datumi, preskakanje ili prekid pri konfliktu, jedna poruka klijentu, otkazivanje od termina nadalje (000303, `AppointmentSeriesService`).
- Preset `salon`: pasivne faze za farbanje i slične usluge; `fitness`: kapacitet grupnog časa; `passive_phases` i `group_sessions` su podržane mogućnosti presetâ.
- Grupni termini: gost bez naloga se prijavljuje kao polaznik, lista čekanja za popunjenu sesiju, ponuda oslobođenog mjesta prvom na listi (prihvatanje = novi polaznik).
- RLS za `document_links` (000304); ostale tabele bez RLS-a razvrstane u `docs/product/RLS-COVERAGE.md`.
- Poruke i opisi komandi koriste "klijent" umjesto "pacijent".

## 2026-12-12 (grana feat/restaurant-table-booking, nije spojeno)

Rezervacija stolova za restorane (spec 006, ADR T-0007); testirano lokalno (PostgreSQL 17), CI, staging i Flutter nisu pokretani.

- Migracije 000201/000202: zone, stolovi (resurs `table`), susjedni stolovi, smjene, trajanje boravka, podešavanja, rezervacije i lista čekanja; sve pod RLS-om.
- Dostupnost i dodjela (jedan sto ili kombinacija susjednih), advisory lock + EXCLUDE, overbooking (zadano isključen), depozit po osobi preko postojećeg mehanizma (iza flaga).
- Javna stranica, widget i JSON API (`/public/tables/*`), link gosta za izmjenu/otkaz, lista čekanja, e-mail potvrda i podsjetnik.
- Panel: pregled sale, postavke stolova, izvještaj popunjenosti i no-show stope. Preset `restaurant` (restoran, kafić, pekara/bar). Lang `tables` u 7 jezika.

## 2026-12-11 (grana feat/remaining-code-tasks, nije spojeno)

Preostali kodno izvodljivi zadaci; razvrstavanje ostatka: `.specify/specs/004-competitive-parity/tasks.md` (sekcija "Razvrstavanje preostalog"). CI, Flutter i staging nisu pokretani.

- X42: `TrustSignalsService` i `ClosureImpactAnalyzer` rade u kontekstu biznisa (`RunsInTenant`); test pod ograničenom ulogom.
- X41 / T304: WhatsApp dolazni webhook (potpis `X-Hub-Signature-256`, verifikacija pretplate): "STOP" = odjava, poruka sa tokenom = opt-in; `wa.me` link.
- ADR T-0001 koraci 1, 3, 4: varijante usluge (000095), pasivne faze (000096), grupni termini sa kapacitetom (000097); sve tri tabele pod RLS-om; lang `service_ext` u 7 jezika.

## 2026-12-10 (grana close-code-tasks, nije spojeno)

Zatvaranje kodnih zadataka koji ne traže ljude ni treće strane; lista i razlozi za ostalo: [`docs/CLOSE-CODE-TASKS.md`](CLOSE-CODE-TASKS.md).
Pravne tvrdnje (tekstovi pristanka, rokovi, DPA) NISU potvrđene; CI i Flutter nisu pokretani.

- `db/schema.sql` se primjenjuje na čistu bazu (FK `appointments.client_package_id` je stajao prije `client_packages`); `SchemaDriftTest` simulira CI job `database`.
- Klijentski portal: tabovi "Poruke i obavijesti" (klijent sam daje/povlači marketinški pristanak) i "Paketi i avansi" (samo čitanje); neobavezna kućica
  za pristanak na formi za zakazivanje. Migracija 000090: uske cross-tenant politike po `termini.patient_identity_id`; portal termini više ne vraćaju prazno pod produkcijskom ulogom.
- Testovi pod ne-privilegovanom DB ulogom (`RestrictedDatabaseRole`) za odjavu iz marketinga, brisanje naloga i API ključ. Nalaz i popravak: ocjene/recenzije u javnom imeniku
  i profilu su bile prazne pod produkcijskom ulogom (000094).
- Anonimizacija brisanja naloga obuhvata poruke u prepisci, komentare recenzija i zahtjeve za prijavu (po pravilu, ne brisanje).
- WhatsApp poziv na ponovni termin: odjava preko potpisane stranice u parametru linka; odobreni šablon nepromijenjen.
- ADR T-0001 korak 2: `services.resource_quantity` (000093), `ResourceReserver`, engine ponuda po broju slobodnih resursa, race test; ADR dopunjen planom za ostale korake.
- Filter djelatnosti u imeniku (000091), boja usluge u kalendaru (000092), link na formu prvog dolaska na potvrdi zakazivanja, OG slika po jeziku (lookup),
  JSON-LD `LocalBusiness` na javnom profilu. ADR T-0005 (TOTP na klijentskom putu: odgođeno).
- Nije verifikovano: CI, Flutter, vizuelni pregled, prevodi (novi tekstovi su nepregledani), produkcijska DB rola na stagingu.

## 2026-12-10 (grana port-from-dental, nije spojeno)

Prenos iz dental-saas (PR #33/#34) onoga što važi za uslužne djelatnosti; tabela statusa u
[`docs/product/PORT-FROM-DENTAL.md`](product/PORT-FROM-DENTAL.md). Pravne tvrdnje (tekstovi pristanka, rokovi čuvanja i brisanja,
obaveza prijave povrede) NISU potvrđene i traže advokata.

- Ispravljeno dvostruko izvršavanje listenera pri prijavi (auto-discovery + `Event::listen`); test `ListenerRegistrationTest`.
- Brisanje naloga (klijent, osoblje, vlasnik): javna stranica `/brisanje-naloga` sa istim odgovorom za svaku adresu, potpisan
  vremenski ogranicen link koji zakazuje brisanje tek POST-om (jednokratno), grace period (`ACCOUNT_DELETION_GRACE_DAYS`, 14),
  otkazivanje, `accounts:process-deletions`, anonimizacija, blokade (nadolazeci termini, aktivna placena pretplata) (migracija 000080).
  Tab "Podaci i privatnost" u klijentskom portalu i stranica u panelu; izvoz podataka vlasnika biznisa; izvoz klijenta dopunjen terminima.
- Marketinski pristanak (`marketing_consents`, RLS, opoziv, audit, verzija teksta; 000081); rođendanske čestitke i pozivi za ponovni termin
  (`clients:recall-invites`) samo uz pristanak, potpisan link za odjavu (POST opoziva) u obje poruke; stari opt-in prepisan samo za rođendan.
- TOTP drugi faktor osoblja sa recovery kodovima, `STAFF_OWNER_TOTP_REQUIRED` + `RequireOwnerTotp` (000082, ADR T-0002, nova zavisnost
  `bacon/bacon-qr-code`); samostalno uključen e-mail kod/TOTP vrijedi i na klijentskoj/mobilnoj prijavi; promjena MFA politike se auditira.
- API ključevi po biznisu (hash, scope, istek, rotacija, audit, rate limit po ključu; 000083, ADR T-0003) i integracioni API;
  `openapi.yaml` (nije ranije postojao), javna `/api-docs` generisana iz ugovora i test koji pada ako ruta nije u ugovoru.
- Retention: `documents:retention-review` (dry-run), `documents:retention-report`, pregled za platform admina.
- Obavijest o neovjerenoj fiskalizaciji na stranicama naplate; runbook `docs/operations/BREACH-RESPONSE.md`; `deploy:check` provjerava
  da su poslovi privatnosti zakazani i upozorava na otvorene odluke.
- Nije preneseno: ZZJZ okvir, AI nacrt bilješke, DICOM/lab nalozi (zdravstveni domen / pravilo 11 AGENTS.md). Nije verifikovano: Flutter, CI,
  vizuelni pregled novih stranica, produkcijski env.

## 2026-12-10 (grana nadjitermin-brand-design)

- Ime proizvoda: "Termini" postaje **NađiTermin** (nadjitermin.com) u konfiguraciji (`APP_NAME`, mail from, plaćanja, SMS/Viber sender),
  ICS (`PRODID`, `UID@nadjitermin.com`), lang paketima (7 jezika), Filament brendu, PWA manifestu, mobilnoj aplikaciji ("NađiTermin Biznis"),
  README i AGENTS. Interni identifikatori i migracije nisu dirani.
- Novi dizajn: Bricolage Grotesque (display) + DM Sans (tijelo), self-hosted; vremenski slotovi kao glavni motiv, krupne obojene
  pločice djelatnosti (9 presetova, vlastite SVG ikone), kartice biznisa sa naslovnim blokom/inicijalima, koralni "Zakaži" CTA.
- Preoblikovano: landing, imenik, profil biznisa, tok zakazivanja, samoprijava sa izborom djelatnosti (pločice), Filament paneli
  (fontovi, pilule, zaobljen kalendar).
- Novi wordmark (SVG, tekst pretvoren u staze), znak, favicon, PWA ikone (192/512/maskable/apple-touch) i OG slika 1200x630.
- A11y: skip-link, fokus, AA kontrasti pločica (vidi `docs/design/DESIGN-SYSTEM.md`).

## 2026-12-10 (grana competitive-parity-code)

- RLS: `DeployCheck::RLS_TABLES` pokriva sve tenant tabele sa RLS-om, test iz `information_schema`; migracija 000070
  daje namjerne cross-tenant rute (platform moderacija recenzija, klijentski portal) pod ne-privilegovanom ulogom.
  MRR u `SystemStatus::growth()` ide kroz `PlanCatalog::monthlyPrice`.
- Presetovi: predlošci poklon bonova (000071), terminologija klijent/pacijent u labelama kartona.
- Paketi: automatska rezervacija termina pri zakazivanju i povrat pri otkazivanju (000072).
- Depozit: javna potpisana stranica uplate iza `PAYMENTS_DEPOSIT_PAGE_ENABLED`; `RefundGateway` (fake + adapteri).
- Generičke forme i saglasnosti sa verzijom i opozivom (000073); provizije osoblja (000074).
- Staff API za mobilnu aplikaciju (potvrda, otkaz, blokade, push token) (000075); naplata pretplate iza flaga (000076).
- ADR T-0001 (pasivne faze, grupni termini, resursi za dvoje) i dokument o Reserve/Meta adapteru; bez koda u jezgru.

## 2026-12-10

- Spec 004 (`.specify/specs/004-competitive-parity/`): spec, plan i tasks za paritet sa konkurencijom.
- Spec 003 `tasks.md`: stanje poslije PR #1-#4, uklonjeni duplirani redovi.
- Novi dokumenti: `docs/design/DESIGN-SYSTEM.md`, `docs/operations/BRAND-ASSETS.md` (paleta indigo + koral),
  `docs/product/OPEN-DECISIONS.md`, `docs/CODEX_REVIEW_2026-12.md`.

## 2026-12-09 do 2026-12-10 (PR #1-#4)

- #1 P0 čišćenje, zeleni CI, `DEPLOYMENT.md`. #2 planovi, depozit, paketi i bonovi. #3 limiti rezervacija,
  QR, CRM, prepiska, sync kalendara, messaging. #4 identitet indigo + koral, sr latinica, landing.
