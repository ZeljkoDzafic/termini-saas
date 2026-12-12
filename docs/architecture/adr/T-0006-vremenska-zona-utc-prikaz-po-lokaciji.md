# T-0006 — Aplikacija i baza u UTC, prikaz po zoni lokacije (port dental-saas ADR-0023)

## Status

Predloženo (preporuka za ljudski pregled; nije definitivna odluka). Provjereno testovima na PostgreSQL 17, ne na živoj bazi.

## Datum

2026-12-11

## Kontekst

`config/app.php` je imao hardkodirano `'timezone' => 'Europe/Sarajevo'`, a `config/database.php` nije postavljao zonu sesije baze (PostgreSQL u
kontejneru radi u UTC). Eloquent upisuje datume kao zidno vrijeme bez pomaka (`Y-m-d H:i:s`), pa je termin kreiran u `Europe/Sarajevo`
čitan kao UTC i pomjeren za 1-2 sata u `timestamptz` kolonama. Isti defekt opisuje dental-saas ADR-0023. Za proizvod čiji je posao
rezervacija termina to je kritičan nalaz (PLAN-DEPLOY-OBJAVA-2026-12, odjeljak 0.6).

## Odluka

- `app.timezone` je `UTC` (`APP_TIMEZONE`, zadano UTC), a sesija baze ima istu zonu (`database.connections.pgsql.timezone`, `DB_TIMEZONE`, zadano `APP_TIMEZONE`).
  Pravilo: app zona i zona sesije baze moraju biti iste; `deploy:check` pada ako `APP_TIMEZONE` nije UTC ili ako se `DB_TIMEZONE` razlikuje.
- Prikaz i unos vremena u panelu osoblja ide kroz zonu lokacije biznisa (`locations.timezone`): `App\Support\Tenancy\DisplayTimezone` razrješava zonu prve
  lokacije biznisa u tekućem kontekstu i registruje se kao `FilamentTimezone` (DateTimePicker, dateTime kolone). Rezerva je `APP_DISPLAY_TIMEZONE`
  (zadano `Europe/Sarajevo`) kad nema konteksta biznisa ili lokacije, odnosno kad je zona na lokaciji neispravna.
- Javni tokovi, widget, kalendar i podsjetnici su i ranije računali po `locations.timezone` (ne po globalnoj zoni) i ostaju nepromijenjeni.

## Posljedice

- Nema podataka koje treba migrirati u ovom repou (proizvod nije u produkciji; nema žive baze). Ako se ikad uključi postojeća baza upisana pod starom
  konfiguracijom, vrijednosti u `timestamptz` kolonama treba provjeriti uzorkom prije puštanja (nije provjereno).
- Carbon objekat u drugoj zoni upisan direktno (`DB::table()->insert(['at' => $carbon])`) i dalje se serijalizuje kao zidno vrijeme bez pomaka; kod mora
  pozvati `->utc()` ili koristiti Eloquent atribute sa kastom. Pravilo ostaje iz ADR-0023.
- Staff forma sa više lokacija u različitim zonama koristi zonu prve lokacije biznisa (po `id`). Zona po zapisu (po lokaciji termina) nije građena; to je
  odluka proizvoda ako biznis ima lokacije u različitim zonama.
- Test `PracticeProviderAbsenceResourceTest` je ažuriran: unos u panelu je lokalno vrijeme biznisa, ne UTC.
