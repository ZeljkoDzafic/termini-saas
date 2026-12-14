# Geo: gradovi i države bivše Jugoslavije

Zajednički modul (`platform/app/Support/Geo`) za sve proizvode: države, administrativne jedinice i gradovi
(BiH, Srbija, Hrvatska, Slovenija, Crna Gora, Sjeverna Makedonija). Izvor podataka je repo `geo-data`
(generator, JSON/CSV, `ATTRIBUTION.md`). **Podaci su iz GeoNames (CC BY 4.0) i Wikidata (CC0): navođenje izvora je obavezno**
(tekst u `geo-data/ATTRIBUTION.md`, treba ga prikazati u proizvodu, npr. u podnožju ili na stranici "O aplikaciji").

> Ovo je preporuka za ljudski pregled, ne konačna ocjena: podaci su mašinski sastavljeni iz javnih izvora i mogu zastarjeti
> ili sadržavati greške (vidi "Poznata ograničenja").

## Sadržaj

| Dio | Gdje |
|---|---|
| Migracija | `app/Support/Geo/database/migrations/*_create_geo_tables.php` (tabele `geo_countries`, `geo_regions`, `geo_cities`) |
| Dataset | `database/data/geo/geo.json` (kopija `geo-data/data/geo.json`) |
| Seeder | `php artisan geo:seed` (idempotentan upsert po prirodnom ključu, chunk 500, nikad ne briše; grad kojeg nema u novom datasetu dobija `is_active=false`) |
| Servis | `App\Support\Geo\GeoService` (`searchCities`, `countries`, `candidates`, `matchExact`) |
| Endpoint | `GET /geo/cities?q=&country=&limit=` i `GET /geo/countries` (javno, `throttle:geo`, `Cache-Control: public, max-age=60`) |
| Blade komponenta | `<x-geo-city-select name="city" country-name="country_code" city-id-name="city_id" :value="$x->city" :city-id="$x->city_id" country="BA" />` |
| Filament | `App\Support\Geo\Filament\GeoFields::city('city','city_id','country_code')` (lista + slobodan unos) |
| BiH entitet | `BosniaEntity::code($cityOrId)` (`srp`/`fbih`/`brcko`), `BosniaEntity::fiscalJurisdiction()` (`ba-srp`/`ba-fbih`) |
| Backfill | `php artisan geo:backfill <tabela> --city-column=city --city-id-column=city_id --country-column=country_code [--apply] [--report=fajl.csv]` |
| Prenos u drugi repo | `scripts/port-geo.sh <app root>` |

Tabele su **globalni referentni podaci**: nemaju `organization_id`, nemaju RLS (po konvenciji repoa se klasifikuju kao
"bez tenant podataka"). Imena imaju prefiks `geo_` jer neki proizvodi već imaju vlastitu tabelu `countries`.
Aplikativna rola mora imati `SELECT` (vet: zadani `GRANT ... ON ALL TABLES` to pokriva).

## Pretraga

`GeoText::key()` normalizuje upit i imena: mala slova, bez dijakritika, ćirilica u latinicu, `đ` kao `dj` i `d`
(upit `Dakovo` i `Djakovo` nađe `Đakovo`, `Cacak` i `Чачак` nađu `Čačak`). Pretraga je prefiksna po nazivu, ćirilici, engleskom nazivu
i aliasima (kolona `search`, ključevi razdvojeni znakom `|`). Rezultati: prvo oni čije ime počinje upitom, zatim po broju stanovnika.
Rezultat je kratko keširan (`geo.route.cache_seconds`, 60 s).

## Slobodan unos i postojeći podaci

Postojeća tekstualna kolona `city` se **ne dira**. Uz nju se dodaje opcionalan `city_id` (FK na `geo_cities`, `nullOnDelete`).
Ako grada nema u listi, korisnik upiše tekst i `city_id` ostaje prazan. `geo:backfill` pokušava upariti postojeći tekst
(bez dijakritika, ćirilica, ISO2/ISO3 država) i popuniti samo prazne `city_id`; neuparene i višeznačne vrijednosti prijavljuje
(i u CSV), nikad ništa ne briše ni ne mijenja u tekstu. Nad tabelama sa RLS pokrenuti ga ulogom koja vidi sve redove (vlasnik/migracijska rola).

## Prikaz po lokalu

`GeoCity::localizedName($locale)` / `GeoRegion::localizedName()`: `sr-Cyrl` (i `mk`) vraća ćirilični naziv ako postoji, `en` engleski,
ostalo latinični. Lokali sa ćirilicom se mogu proširiti u `config/geo.php` (`cyrillic_locales`). Ćirilični nazivi koje nijedan izvor
ne daje nastaju transliteracijom latiničnog naziva (samo BA, RS, ME) i u dataset-u su označeni `name_cyr_src=transliteration`.

## Kosovo i Metohija (poslovna odluka vlasnika)

Zadano (`GEO_KOSOVO_MODE=serbia`): gradovi Kosova i Metohije su dio Srbije (država `RS`, oblast `kim`, zasebna oblast "Kosovo i Metohija" za filtriranje).
`GEO_KOSOVO_MODE=separate` prikazuje ih pod zasebnom državom `XK`, a Srbija ih više ne sadrži. **Podaci u bazi se ne mijenjaju**, samo prikaz i filteri.
Status Kosova je politički sporan; zadani način je odluka vlasnika proizvoda i treba je svjesno potvrditi, jer može uticati na korisnike iz tog područja.

## BiH: entitet i fiskalna jurisdikcija

Svaki bosanskohercegovački grad nosi entitet (`area_code`: `srp`, `fbih`, `brcko`), a opština/općina ima lanac
opština -> kanton (samo FBiH) -> entitet. `BosniaEntity::fiscalJurisdiction()` vraća `ba-srp` / `ba-fbih`. Za Brčko distrikt vraća
`null` (fail closed) dok se ne postavi `GEO_BRCKO_FISCAL_JURISDICTION`. [PROVJERA] Brčko ima vlastitu poresku upravu; koji režim važi treba potvrditi.

## Integracija u ovom repou (NađiTermin)

* Migracija `0001_01_01_000308_add_geo_city_id_to_locations`: opcioni `locations.geo_city_id`; `locations.city` ostaje slobodan tekst. Postojeći šifarnik `cities`/`CityLookup` je netaknut.
* `LocationForm`: iznad polja `city` je pretraživa lista (`GeoFields::citySelect`); `CityLookup::suggestNames()` dopunjava datalist gradovima iz geo liste (samo prijedlog).
* `db/schema.sql` ima novu sekciju za geo tabele i kolonu.
* Backfill: `php artisan geo:backfill locations --city-id-column=geo_city_id --country-column=country_code`.

## Poznata ograničenja

* Poštanski brojevi postoje samo za RS, HR, SI i MK (jedini izvori sa dozvolom); za BA, ME i Kosovo polje je prazno.
* Slovenija: nema statističkih regija (izvori ih ne daju pouzdano), grad je vezan za općinu.
* Kosovo i Metohija: nisu modelovani srpski okruzi, grad je vezan za opštinu u oblasti `kim`.
* Broj stanovnika je iz GeoNames i često je 0/nepoznat za manja naselja (tada se sortira po imenu).
* Broj jedinica lokalne samouprave u BiH dolazi iz GeoNames i treba ga provjeriti prema zvaničnoj listi prije oslanjanja na punu potpunost.

## Ažuriranje podataka

1. U `geo-data`: `python3 generator/fetch.py && python3 generator/build.py && python3 generator/validate.py`.
2. `scripts/port-geo.sh <app>` (ili ručno kopirati `geo.json`) pa `php artisan geo:seed`.
