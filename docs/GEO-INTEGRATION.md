# Geo: integracija u ovom repou

Opšti opis modula: `docs/GEO.md`.

## Šta je povezano (NađiTermin)

* Migracija `0001_01_01_000308_add_geo_city_id_to_locations`: opcioni `locations.geo_city_id`; `locations.city` ostaje slobodan tekst. Postojeći šifarnik `cities`/`CityLookup` je netaknut.
* `LocationForm`: iznad polja `city` je pretraživa lista (`GeoFields::citySelect`); `CityLookup::suggestNames()` dopunjava datalist gradovima iz geo liste (samo prijedlog).
* `db/schema.sql` ima novu sekciju za geo tabele i kolonu.
* Backfill: `php artisan geo:backfill locations --city-id-column=geo_city_id --country-column=country_code`.
