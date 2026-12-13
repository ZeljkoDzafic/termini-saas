# Pokrivenost RLS-a (stanje 2026-12-13)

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

## Tabele bez RLS (izolacija samo Eloquent scope + policy), uslovi za sljedeci korak

Ovo je preporuka za pregled sigurnosti, ne konacan zakljucak. Ostalih šest tabela (subscriptions i sponsored_campaigns su prešle u 000306, vidi gore) NIJE zasticeno u ovom koraku jer svaka ima citaoca koji danas radi bez konteksta i ne moze se
bezbjedno prebaciti bez promjene ponasanja koju treba provjeriti na stagingu. `deploy:check` ih i dalje ispisuje kao upozorenje; ni za jednu nema potvrdjenog cross-tenant curenja.

| Tabela | Razlog | Uslov (sta mora biti napravljeno prije RLS-a) |
|---|---|---|
| `provider_engagements` | JAVNO: imenik (`PracticeSearchService` EXISTS, `PublicProfileService`, `LandingShowcase`, `TrustSignalsService`) cita je u sirokom SQL-u preko biznisa, plus `EntitlementService` i `SendLicenseExpiryNotifications` | politika `public_listed_read` (`booking_enabled` + objavljena lokacija) i prebacivanje `LicenseExpiry`/`Entitlement` brojanja u kontekst biznisa; pregled SQL-a imenika pod ulogom |
| `practice_relationships` | PORTAL (`ShareableOrganizations`, `WhatsAppStopHandler`, marketing saglasnosti) + javni booking (`relate()`) | `patient_own_read` + upis iz javnog toka u kontekstu biznisa; sva tri citaoca preko `CrossTenantAccess::forPatient` |
| `organization_memberships` | KORISNIK: prijava, izbor biznisa i `TenantMembershipChecker` citaju clanstva prije ikakvog konteksta | politika po prijavljenom korisniku (`termini.user_id`) koju postavlja middleware autentikacije; nema nacina da se izvede bez nove sesijske varijable i provjere prijave pod ulogom |
| `invoices`, `payments` | PORTAL (avansi/depoziti) + platni webhook (`OnlinePaymentService` trazi uplatu po referenci bez konteksta) | webhook mora iz reference uplate otvoriti kontekst biznisa (referenca nema `organization_id`; traži se lookup tabela ili potpisan `organization_id` u povratnom URL-u); `patient_own_read` preko termina |
| `notification_log` | QUEUE + PLATFORMA: `DeliveryReceiptRecorder` (izvjestaj o dostavi, vanjski webhook) trazi red po `provider_message_id` bez konteksta; `EntitlementService` broji poruke | `platform_admin_access` + izvjestaj o dostavi mora nositi biznis (ili sistemski kontekst) |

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
