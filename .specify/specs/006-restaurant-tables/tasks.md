# Tasks — Spec 006 Rezervacija stolova za restorane

Status: `[ ]` todo, `[~]` u toku, `[x]` gotovo, `[!]` blokirano.

## Podaci
- [x] R01 Migracije 000201/000202 (stolovi, zone, smjene, trajanje, rezervacije, lista čekanja) + RLS FORCE + `db/schema.sql`.
- [x] R02 Modeli, `ResourceType::Table`, `Location.table_booking_enabled`, `Appointment::tableReservation`.
- [x] R03 `DeployCheck::RLS_TABLES`, `TenantOwnedRowFactory`, `CrossTenantRlsTest`/`TenantIsolationTest` pokrivenost.

## Domen
- [x] R04 `TableAssigner` (jedan sto, minimalna kombinacija susjednih stolova).
- [x] R05 `TableAvailability` (slotovi, trajanje po društvu, buffer, kapacitet smjene, zatvaranja, overbooking).
- [x] R06 `TableReservationService` (advisory lock + EXCLUDE, book, walk-in, reschedule, move, životni ciklus, audit).
- [x] R07 Depozit po osobi (`DepositService::requirementForAmount/holdExisting`), no-show politika.
- [x] R08 Lista čekanja, obavijest pri oslobađanju, e-mail potvrda/podsjetnik, `tables:send-reminders`, neutralan tekst SMS podsjetnika.

## Javni tok
- [x] R09 Livewire stranica `/biznisi/{slug}/rezervacija-stola`, link gosta (pregled, izmjena, otkaz), profil CTA, widget.
- [x] R10 JSON API `/public/tables/{slug}/*` + OpenAPI (izvor i kopija).

## Panel
- [x] R11 Pregled sale (plan, dnevna lista, kapacitet po smjeni, nova rezervacija, walk-in, premještanje, dolazak/no-show).
- [x] R12 Postavke stolova (zone, stolovi, susjedstvo, smjene, trajanje, pravila, depozit, overbooking).
- [x] R13 Izvještaj popunjenosti i no-show stope.

## Preset i jezici
- [x] R14 Preset `restaurant` (restoran, kafić, pekara/bar), sekcija `tables`, capability `restaurant_tables`.
- [x] R15 `lang/*/tables.php` i dopune `presets.php` za 7 jezika.

## Dokumentacija
- [x] R16 Ova specifikacija i ADR `T-0007`.

## Otvoreno
- [ ] O01 Pregled prevoda od izvornih govornika (hr, sl, mk); vizuelni pregled stranica (nije snimljen screenshot).
- [x] O02 Crtež sale po koordinatama: prikaz i prevlačenje stolova (`grid_x/grid_y`, mreža 0-100) u postavkama sale, položaj i kao brojevi u listi stolova, prikaz plana u pregledu sale. Smjene preko ponoći (000301, `TableShift::window`). Spajanje gostiju po telefonu/e-mailu uz pristanak iza flaga `table_settings.guest_matching_enabled` (zadano isključeno, 000302, slijepi indeks po biznisu, odluka D8 dopunjena u ADR T-0007). Testovi: `TableFinalWaveTest`.
- [x] O03 Javni tokovi (pregled termina, rezervacija sa spajanjem gosta, lista čekanja, link gosta) provjereni pod ograničenom DB ulogom (`TablePublicFlowRestrictedRoleTest`); provjera na stagingu sa stvarnom ulogom ostaje (PODEŠAVANJE).
