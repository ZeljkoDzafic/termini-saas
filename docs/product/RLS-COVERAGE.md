# Pokrivenost RLS-a (stanje 2026-12-13)

Sve tenant tabele (sa `organization_id`) imaju RLS; nema tabela koje drže samo Eloquent scope + policy (`DeployCheck::SCOPE_ONLY_TABLES` je prazna).

Ovo je pregled za ljudski pregled, ne definitivan sigurnosni zaključak.

`DeployCheck::RLS_TABLES` sadrži sve tenant tabele sa RLS (ENABLE + FORCE + politika). `RlsCoverageTest`
(`tests/Feature/Authorization/CrossTenantRlsTest`) čita `information_schema` i pada ako se pojavi tabela sa
`organization_id` koja nije ni u `RLS_TABLES` ni u `DeployCheck::SCOPE_ONLY_TABLES`.

## Dodano u grani port-from-dental

`marketing_consents` (000081) i `api_keys` (000083) imaju ENABLE + FORCE + politiku `tenant_isolation` i nalaze se u `RLS_TABLES`;
fixture u `TenantOwnedRowFactory`. `account_deletion_requests` (000080) nema `organization_id` (globalna, vezana za `users`) pa nije tenant tabela.
Javna odjava (`MarketingOptOutController`) i brisanje naloga (`AccountAnonymizer`) otvaraju po biznisu transakciju sa
`termini.organization_id`, isto kao `PatientExportService`; provjereno pod ne-privilegovanom ulogom u testu (close-code-tasks), na stagingu nepotvrđeno.

## Dodano u grani feat/remaining-code-tasks

`service_variants` (000095), `service_phases` (000096) i `appointment_attendees` (000097) imaju ENABLE + FORCE + `tenant_isolation`, nalaze se u `DeployCheck::RLS_TABLES`
i imaju fixture u `TenantOwnedRowFactory`; javni tok ih čita unutar konteksta biznisa (`RunsInTenant`), pa nije potrebna cross-tenant politika. U ovom repou nema fajlova
`tenant-tables.php` ni `ChildTableAndPolicyInventoryTest` (to su obrasci drugih repoa); ekvivalent je `RLS_TABLES` + `CrossTenantRlsTest` (svaka tabela sa `organization_id`).
`TrustSignalsService` i `ClosureImpactAnalyzer` (ranije "poznato, nije ispravljeno") sada rade u kontekstu biznisa (`RunsInTenant`), provjereno pod ograničenom ulogom.

## Dodano u grani feat/final-wave

`appointment_series` (000303) i `table_guest_keys` (000302) imaju ENABLE + FORCE + `tenant_isolation`, nalaze se u `DeployCheck::RLS_TABLES` i imaju fixture u
`TenantOwnedRowFactory`; čitaju ih samo tokovi u kontekstu biznisa (panel, `RunsInTenant`). `document_links` (000304) dobija RLS: dijete je `documents` (već pod RLS-om), pa
je jedini put do njega kroz dokument u kontekstu biznisa. Javni tokovi rezervacije stola (pregled termina, rezervacija, lista čekanja, link gosta) provjereni su pod ograničenom
ulogom (`TablePublicFlowRestrictedRoleTest`).

## Dodano u grani feat/close-final (migracija 000305)

Jedanaest tabela koje su imale samo Eloquent scope + policy dobilo je ENABLE + FORCE + `tenant_isolation` i `platform_admin_access` (platform panel, `termini.platform_admin = 'on'`),
i nalaze se u `DeployCheck::RLS_TABLES`: `locations`, `location_opening_hours`, `location_languages`, `location_closures`, `services`, `price_items`, `public_profiles`, `resources`,
`resource_blocks`, `engagement_schedules`, `provider_absences`. Javni tokovi bez tenant konteksta dobijaju UZE, SELECT-only politike koje otkrivaju samo ono sto je vec javno po
aplikacionom pravilu (DB ih sada nameće, ne samo upit):

| Tabela | Javna / portal politika (SELECT) |
|---|---|
| `locations` | `public_listed_read` (`public_listed`), `patient_own_read` (lokacija klijentovog termina) |
| `location_opening_hours`, `location_languages` | `public_listed_read` (samo za objavljenu lokaciju) |
| `location_closures` | `public_published_read` (`published`) |
| `services` | `public_listed_read` (`public`), `patient_own_read` (usluga klijentovog termina) |
| `price_items` | `public_listed_read` (samo uz javnu uslugu) |
| `public_profiles` | `public_published_read` (`published`) |
| `provider_absences` | `cross_practice_shared_read` (`cross_practice_shared` ili bez organizacije; to je tacno ono sto `CrossPracticeBusyMask` smije vidjeti) |
| `resources`, `resource_blocks`, `engagement_schedules` | nema javne politike: citaju ih samo tokovi u kontekstu biznisa (slot engine radi u `within()`) |

Sistemski tokovi koji su morali u kontekst (inace bi ih RLS tiho ispraznio za neobjavljenu lokaciju): TV ekran cekaonice, rjesavanje poddomene (`TenantResolver`), obrazac za unos
klijenta, popis lokacija u `tables:send-reminders` i trazenje lokacije termina u `PublicBookingService` (platformski kontekst kroz `CrossTenantAccess::asPlatformAdmin`, koji sada vraca
prethodnu vrijednost varijable); `EntitlementService::usage(Locations)` broji u kontekstu biznisa; ICS feed providera ide biznis po biznis (angazmani). Provjereno pod ograniceno
ulogom: `PublicAndPlatformTablesRlsTest` (svaka tabela: bez konteksta 0 redova, kontekst A ne vidi B, platformski admin vidi sve, upis u tudji biznis pada, javne politike otkrivaju samo
javno), `PublicFlowsRestrictedRoleTest` (imenik, javni profil, widget, sitemap, naslovna, javna rezervacija gosta), `ReminderJobsRestrictedRoleTest` (podsjetnici),
`SystemLookupsRestrictedRoleTest`, `ProviderCalendarFeedTest` i postojeci `*RestrictedRole*` testovi (portal, webhook za WhatsApp STOP, rezervacija stola, recenzije). Nije zamjena za
provjeru na stagingu sa stvarnom ulogom; politike ne mogu suziti KOLONE (javni red je vidljiv cijeli, aplikacija bira sta vraca).

## Dodano u grani feat/finish-all (migracija 000306)

`subscriptions` i `sponsored_campaigns` imaju ENABLE + FORCE + `tenant_isolation` i `platform_admin_access`, nalaze se u `DeployCheck::RLS_TABLES` (fixture u `TenantOwnedRowFactory` je vec postojao).
`sponsored_campaigns` ima jedinu javnu politiku `public_active_read` (SELECT, `active = true AND period @> now()`): isto sto javni imenik vec prikazuje uz oznaku reklame.
Pretplate nemaju javnu politiku; kod koji ih dira je prebacen u kontekst:

| Citalac / pisac | Kontekst |
|---|---|
| `EntitlementService::state` (plan biznisa, zove se iz javnih tokova i panela) | `RunsInTenant` za trazenu organizaciju (prethodna vrijednost varijable se vraca) |
| `SubscriptionService` (start, trial, promjena plana, prelazi statusa) | `RunsInTenant` za organizaciju pretplate |
| `SubscriptionService::expireDueTrials` (scheduler) | citanje kao platforma (`CrossTenantAccess::asPlatformAdmin`), izmjena po biznisu |
| `SubscriptionBillingService::handle` (webhook naplate, referenca nema `organization_id`) | cijela obrada kao platforma |
| `AccountAnonymizer` (provjera placene pretplate) | `inOrganizationInt` |
| `SystemStatus` (broj pretplata i MRR u platform panelu) | platforma |

Provjereno pod ograniceno ulogom: `SubscriptionsAndCampaignsRlsTest` (bez konteksta 0 redova, A ne vidi B, platforma vidi sve, upis/brisanje tudjeg pada, plan se razrjesava bez konteksta, istek probnog perioda i webhook rade, javna kampanja samo kad je aktivna i u periodu). Nije zamjena za provjeru na stagingu sa stvarnom ulogom.

## Dodano u grani feat/last-code (migracija 000307)

Preostalih šest tabela ima ENABLE + FORCE + `tenant_isolation` i `platform_admin_access` (platform panel i sistemski tokovi, `termini.platform_admin = 'on'`) i nalaze se u `DeployCheck::RLS_TABLES`;
`DeployCheck::SCOPE_ONLY_TABLES` je sada prazna (`deploy:check` više ne ispisuje upozorenje). Fixture za sve šest su u `TenantOwnedRowFactory` (dodan `OrganizationMembership`).
Nova sesijska varijabla `termini.user_id` (`CrossTenantAccess::forUser`, transakcijska, vraća prethodnu vrijednost) postoji samo za čitanje vlastitih članstava prije konteksta biznisa.

| Tabela | Uža politika (SELECT) | Čitaoci i pisci bez konteksta, kako su riješeni |
|---|---|---|
| `provider_engagements` | `public_listed_read`: angazman na javno objavljenoj lokaciji (`locations.public_listed`) | imenik, javni profil, widget, naslovna i pretraga (EXISTS "prima nove klijente") čitaju kroz tu politiku; istek licenci (`licenses:notify-expiring`), ICS feed osoblja i `TrustSignalsService` traže angazmane kao platforma (`CrossTenantAccess::asPlatformAdmin`, samo `organization_id`) pa rade po biznisu u njegovom kontekstu; `EntitlementService` (broj članova tima, `providerIsCounted`) radi u `RunsInTenant` |
| `practice_relationships` | `patient_own_read`: red sa `patient_identity_id = termini.patient_identity_id` | `ShareableOrganizations`, izvoz podataka klijenta, marketing saglasnosti i `WhatsAppStopHandler` čitaju kroz `CrossTenantAccess::forPatient`; `AccessEvaluator` (care_relationship) provjerava u `RunsInTenant` biznisa koji se provjerava; upisi (javna rezervacija, rezervacija stola, lista čekanja, unos klijenta) već rade u kontekstu biznisa |
| `invoices` | `patient_own_read`: `patient_identity_id` = klijent iz sesije | klijent vidi samo svoje račune (samo čitanje); sve ostalo je u kontekstu biznisa (panel, depoziti u javnom toku preko `PublicBookingService::within`) |
| `payments` | `patient_own_read`: uplate po vlastitim računima | webhook naplate: `OnlinePaymentService::settle` jednim uskim upitom (samo `organization_id` po `provider_reference`, platformski/sistemski kontekst) otkriva biznis, pa se zaključavanje, prelaz stanja i događaji (`PaymentCompleted`) rade u `RunsInTenant` tog biznisa; nepoznata referenca i dvije uplate sa istom referencom ostaju `UnknownReference` / `AmbiguousReference` |
| `organization_memberships` | `user_own_read`: `user_id = termini.user_id` (samo SELECT) | prijava (`SelectActiveOrganizationOnLogin`), `User::canAccessPanel`, `TenantMembershipChecker` (zove ga `ResolveTenant` prije konteksta), `ResolveApiTenant`, `RequireOwnerTotp`, `StaffTokenController`, `StaffEngagementController` i `AccountAnonymizer` (vlastita članstva) čitaju kroz `CrossTenantAccess::forUser`; tuđa članstva (npr. "ima li biznis drugog vlasnika") i svi upisi traže kontekst biznisa; nema načina da korisnik vidi tuđe članstvo ni u istom biznisu bez konteksta |
| `notification_log` | nema (nema javnog ni portal čitanja) | pisci i dedup upiti (podsjetnici, ponovni pozivi, poruke nakon posjete, obavještenja, rasporedi, kaskada, obavještenja o isteku licenci) rade u kontekstu biznisa; `EntitlementService` broji poruke u `RunsInTenant`; izvještaj o dostavi (`DeliveryReceiptRecorder`, vanjski webhook) traži red po `provider_message_id` kao platforma, a izmjenu radi u `RunsInTenant` biznisa reda; `SystemStatus` (pregled isporuke i grešaka) i panel "Logovi obavještenja" su platformski |

Dodatno ispravljeno: `AccountAnonymizer` skida klijentove lokacije sa imenika u kontekstu tog biznisa (ranije je upit nad `locations` mogao pogoditi kontekst drugog biznisa).

Provjereno pod ograničenom ulogom (NOSUPERUSER NOBYPASSRLS): `RemainingTablesRlsTest` (svaka tabela: bez konteksta 0 redova, A ne vidi B, platforma vidi sve, brisanje tuđeg pada; javna politika samo za objavljenu lokaciju; klijent vidi samo svoje odnose, račune i uplate
i ne može pisati; korisnik vidi samo vlastita članstva i prijava/provjera članstva rade prije konteksta; webhook uplate po referenci; izvještaj o dostavi; istek licenci; imenik, profil i pretraga sa angazmanima; API osoblja; provjera pristupa panelu i stvarna stranica panela),
te postojeći `*RestrictedRole*` testovi (portal, WhatsApp STOP, rezervacija stola, recenzije, podsjetnici, javni tokovi, ICS feed).

Šta NIJE dokazano i ostaje za pregled: provjera na stagingu sa stvarnom ulogom `termini_app` (`deploy:check` + stvarni zahtjevi), puna Filament navigacija panela pod ograničenom ulogom (provjerena je samo početna stranica; ostale stranice koriste ranije uvedene
tabele sa RLS-om, ali ih nijedan test ne obilazi sve), i produkcijski podaci (nijedan test ne zamjenjuje migraciju na bazu sa stvarnim redovima). Politike ne mogu suziti KOLONE: `provider_engagements.public_listed_read` otkriva cijeli red angazmana na objavljenoj lokaciji (aplikacija bira šta vraća).
`DemoSeeder` i `DemoScheduleSeeder` pišu bez konteksta biznisa (kao i za ranije tabele sa RLS-om) pa ih treba pokretati kao vlasnik baze, ne kao `termini_app`.

## Namjerne cross-tenant rute (migracija 000070)

- `termini.platform_admin = 'on'`: `PlatformAdminRlsContext` (platform panel, samo `is_platform_admin`) omotava zahtjev u transakciju; politika `platform_admin_access` na `reviews` (moderacija).
- `termini.patient_identity_id`: `CrossTenantAccess::forPatient` (klijentski portal); politika `patient_own_read` (samo SELECT) na `reviews` i `waitlist_entries`.
- Dopunjeno u grani close-code-tasks (migracije 000090 i 000094), provjereno testovima pod ograničenom ulogom (`PatientSelfServiceRlsTest`,
  `NewFlowsRestrictedRoleTest`, `PublicReviewsRestrictedRoleTest`):
  - `patient_own_read` (SELECT, po `termini.patient_identity_id`): `appointments`, `client_packages`, `package_redemptions` (preko paketa), `appointment_deposits` (preko termina); finansijski podaci klijentu su samo za čitanje.
  - `marketing_consents`: `patient_own_read`, `patient_own_insert` (samo izvor `patient_portal`/`online_booking`, ne opozvan red, samo uz aktivan odnos u `practice_relationships`), `patient_own_update`; nema DELETE.
  - `public_reviewed_read` (SELECT na `appointments` samo uz objavljenu recenziju): javni imenik/profil vežu recenziju sa terminom bez tenant konteksta. Politika ne može suziti kolone (nepotvrđeno pregledom sigurnosti).
  - Ispravljeno 2026-12-11: `TrustSignalsService` i `ClosureImpactAnalyzer` rade u kontekstu biznisa (`TrustAndClosureRestrictedRoleTest`).
- Obrazac testa pod produkcijskom ulogom: `tests/Support/RestrictedDatabaseRole.php` (CREATE ROLE NOSUPERUSER NOBYPASSRLS, `SET LOCAL ROLE`, seed kao vlasnik, tok kao ograničena rola; svaki korak briše RLS varijable). Nije zamjena za provjeru na stagingu sa stvarnom ulogom.
