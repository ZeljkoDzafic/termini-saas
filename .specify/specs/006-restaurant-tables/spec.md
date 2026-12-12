# Spec 006 — Rezervacija stolova za restorane

Status: implementirano na grani `feat/restaurant-table-booking` (2026-12-12). Odluke D1-D17: `docs/architecture/adr/T-0007-rezervacija-stolova-za-restorane.md`.

## Cilj
Restoran, kafić ili pekara/bar prima rezervacije stolova online (stranica, widget, JSON API), a osoblje vodi salu: plan stolova, walk-in, premještanje, dolazak i no-show,
dnevnu listu, kapacitet po smjeni i izvještaj. Postojeći engine se koristi (termini, resursi sa EXCLUDE, depozit, podsjetnici, preseti).

## Ustavni checklist (§8)
### Scenario
1. Gost bira broj gostiju, dan i slobodno vrijeme, ostavlja kontakt i napomenu (alergije, povod) i odmah dobija potvrdu (ili zahtjev); e-mail sa linkom za izmjenu/otkaz.
2. Kad je puno, gost se upisuje na listu čekanja i dobija obavijest kad se sto oslobodi.
3. Velika društva plaćaju depozit po osobi (iza flaga); kasno otkazivanje ili no-show zadržava depozit.
4. Osoblje vidi salu po zonama i smjenama, dodaje rezervacije i walk-in, premješta na drugi sto, bilježi dolazak, sjedanje, završetak i no-show.
5. Vlasnik podešava zone, stolove (kapacitet, spajanje), smjene po danu, trajanje boravka po veličini društva, buffer, interval, najveće društvo i overbooking (zadano isključen).
6. Vlasnik bira preset `restaurant` (restoran, kafić, pekara/bar) i dobija primjer postavke.
### Pravilo autorizacije
- Javni tok: bez prijave, samo `public_listed` lokacija sa `table_booking_enabled`; tenant kontekst postavlja servis (`RunsInTenant`), potpisan link gosta (organizacija + rezervacija, rok = kraj boravka).
- Panel: pregled sale i akcije prate `AppointmentPolicy` (viewAny/create/update); postavke samo `owner_admin`; izvještaj `billing.read` (`InvoicePolicy::viewAny`).
### Model podataka
Migracije `0001_01_01_000201` (resource_type `table`, `locations.table_booking_enabled`, `table_settings`, `dining_areas`, `dining_tables`, `table_adjacencies`, `table_shifts`,
`table_dwell_rules`) i `000202` (`table_reservations`, `table_waitlist_entries`). Sve nove tabele: RLS ENABLE + FORCE + `tenant_isolation`; `DeployCheck::RLS_TABLES`; `db/schema.sql`.
Napomena i e-mail su šifrovani (`EncryptedBinary`). Sto je i red u `resources`.
### Audit događaj
`table_reservation.created|rescheduled|moved|cancelled|confirmed|no_show`, `table_setup.saved`, `presets.applied` (sekcija tables), plus `appointment.status_changed` iz životnog ciklusa. Kontekst: samo id-ovi i brojevi.
### Acceptance test
`tests/Feature/Tables/*`: dodjela (jedan sto, kombinacija, min/max), dostupnost (mreža, trajanje po društvu, buffer, kapacitet smjene, overbooking), životni ciklus, trka sa drugom konekcijom,
javni API i stranica, link gosta, lista čekanja, e-mail neutralnost i podsjetnik, depozit, panel, preset, paritet jezika; tenant izolacija: `TenantIsolationTest`, `CrossTenantRlsTest`, `RlsCoverage`.
### Plan migracije
Samo aditivno; `down()` uklanja tabele i kolonu i vraća CHECK na `resources`. Postojeći biznisi su netaknuti (`table_booking_enabled = false`).

## Van dosega
Fiskalizacija i porezi, narudžbe i napojnice, crtež sale (drag and drop), smjene preko ponoći, deduplikacija gostiju po telefonu, SMS plaćeni po rezervaciji.
