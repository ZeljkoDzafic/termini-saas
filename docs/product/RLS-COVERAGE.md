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

## Tabele bez RLS (izolacija samo Eloquent scope + policy)

`document_links, engagement_schedules, invoices, location_closures, location_languages, location_opening_hours,
locations, notification_log, organization_memberships, payments, practice_relationships, price_items,
provider_absences, provider_engagements, public_profiles, resource_blocks, resources, services,
sponsored_campaigns, subscriptions`.

Razlog: čitaju ih javni tokovi bez tenant konteksta (imenik, javni booking, `PublicBookingService`), platni
webhookovi i queue poslovi. Uključivanje RLS-a traži za svaku zasebnu cross-tenant politiku (po uzoru na
`reviews`) i provjeru na stagingu pod ne-privilegovanom ulogom. Ostaje otvoreno; `deploy:check` ih ispisuje kao upozorenje.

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
