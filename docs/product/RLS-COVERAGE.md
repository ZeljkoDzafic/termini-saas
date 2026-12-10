# Pokrivenost RLS-a (stanje 2026-12-10)

Ovo je pregled za ljudski pregled, ne definitivan sigurnosni zaključak.

`DeployCheck::RLS_TABLES` sadrži sve tenant tabele sa RLS (ENABLE + FORCE + politika). `RlsCoverageTest`
(`tests/Feature/Authorization/CrossTenantRlsTest`) čita `information_schema` i pada ako se pojavi tabela sa
`organization_id` koja nije ni u `RLS_TABLES` ni u `DeployCheck::SCOPE_ONLY_TABLES`.

## Dodano u grani port-from-dental

`marketing_consents` (000081) i `api_keys` (000083) imaju ENABLE + FORCE + politiku `tenant_isolation` i nalaze se u `RLS_TABLES`;
fixture u `TenantOwnedRowFactory`. `account_deletion_requests` (000080) nema `organization_id` (globalna, vezana za `users`) pa nije tenant tabela.
Javna odjava (`MarketingOptOutController`) i brisanje naloga (`AccountAnonymizer`) otvaraju po biznisu transakciju sa
`termini.organization_id`, isto kao `PatientExportService`; nepotvrđeno pod ne-privilegovanom ulogom na stagingu.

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
- Nepotvrđeno: `appointments` u portalu (`PatientPortalAppointments`) također čita cross-tenant i vjerovatno traži istu vrstu politike; provjeriti na stagingu.
