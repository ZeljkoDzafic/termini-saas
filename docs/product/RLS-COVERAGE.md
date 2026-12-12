# Pokrivenost RLS-a (stanje 2026-12-10)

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

## Tabele bez RLS (izolacija samo Eloquent scope + policy), razvrstane

Ovo je preporuka za pregled sigurnosti, ne konačan zaključak. Pod ne-privilegovanom ulogom RLS se ne vidi u običnom testu (lokalna i CI rola je superuser), pa se svaka tabela
ispod uključuje tek uz poseban test pod `RestrictedDatabaseRole` i provjeru na stagingu. Legenda razloga: JAVNO = čitaju je javni tokovi bez tenant konteksta (imenik, javni
booking, widget, sitemap), PLATFORMA = čita je platformski panel preko svih biznisa (traži `platform_admin_access` politiku kao na `reviews`), PORTAL = čita je klijentski portal
preko više biznisa (traži `patient_own_read`), KORISNIK = vezana za korisnika preko biznisa (prijava, izbor biznisa), QUEUE = piše je posao u redu bez konteksta.

| Tabela | Razlog | Šta traži prije RLS-a |
|---|---|---|
| `locations`, `location_opening_hours`, `location_languages`, `location_closures` | JAVNO (imenik, profil, widget, sitemap) | politika `public_listed_read` (SELECT samo za `public_listed`) + tenant politika za pisanje; provjera kolona koje javnost ne smije vidjeti |
| `services`, `price_items` | JAVNO (cjenovnik, widget, JSON-LD) | politika čitanja samo za `public = true` / aktivne stavke |
| `resources`, `resource_blocks`, `provider_engagements`, `engagement_schedules`, `provider_absences` | JAVNO (javna dostupnost termina i `CrossPracticeBusyMask`) | javni slot engine mora u `within()` kontekst biznisa; `CrossPracticeBusyMask` je namjerno cross-tenant (zauzetost osoblja u više biznisa) pa traži užu politiku |
| `public_profiles` | JAVNO | politika čitanja za objavljene profile |
| `practice_relationships` | PORTAL + javni booking (`relate()`) | `patient_own_read` + upis iz javnog toka u kontekstu biznisa |
| `organization_memberships` | KORISNIK (prijava, izbor biznisa, `TenantMembershipChecker`) | politika po `user_id` (SELECT) |
| `invoices`, `payments` | PORTAL (avansi/depoziti), platni webhook | `patient_own_read` preko termina/depozita; webhook mora otvoriti kontekst biznisa iz reference uplate |
| `notification_log` | QUEUE + PLATFORMA (pregled logova) | `platform_admin_access`; pisanje iz poslova već nosi `organization_id`, ali neki pišu bez konteksta |
| `subscriptions`, `sponsored_campaigns` | PLATFORMA (+ `EntitlementService` čita pretplatu pri svakom zahtjevu) | `platform_admin_access`; `EntitlementService` mora u kontekst biznisa |

`document_links` je izašla iz ove liste (vidi iznad). Ni za jednu tabelu iz tabele nema cross-tenant curenja koje je potvrđeno testom; rizik je da politika bez provjere
pod stvarnom ulogom pokvari javni ili platformski tok, zato se ne uključuju naslijepo. `deploy:check` ih i dalje ispisuje kao upozorenje.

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
