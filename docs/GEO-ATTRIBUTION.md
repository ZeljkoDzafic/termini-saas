# Attribution and licences

The datasets in `data/` are derived works. Anything that redistributes them (including the Laravel
module built from them) must keep this notice and show the attribution below in the product (for
example in the footer, the "About" page or the open-source notices page).

## Required attribution text

> Geographic data: GeoNames (https://www.geonames.org), licensed under CC BY 4.0
> (https://creativecommons.org/licenses/by/4.0/), and Wikidata (https://www.wikidata.org), CC0 1.0.
> The data was modified: filtered, merged, de-duplicated and re-structured.

## Sources

| Source | Used for | Licence | Verified |
|---|---|---|---|
| GeoNames gazetteer dumps `https://download.geonames.org/export/dump/<CC>.zip` (BA RS HR SI ME MK XK) | places, coordinates, population, administrative divisions | Creative Commons Attribution 4.0 | `readme.txt` of the dump: "This work is licensed under a Creative Commons Attribution 4.0 License" (checked on the day of the build, `cache/readme.txt`) |
| GeoNames alternate names `.../dump/alternatenames/<CC>.zip` | Cyrillic names, aliases | CC BY 4.0 | same |
| GeoNames postal codes `https://download.geonames.org/export/zip/<CC>.zip` | postal codes | CC BY 4.0 | same site; published files exist only for **RS, HR, SI, MK** |
| GeoNames `countryInfo.txt` | ISO3, phone code, currency | CC BY 4.0 | same |
| Wikidata SPARQL (`query.wikidata.org`) via `P1566` (GeoNames ID) | names in sr (Cyrillic) / bs / hr / en / mk, country names, `P131` containment | CC0 1.0 | https://www.wikidata.org/wiki/Wikidata:Licensing |

Wikidata is CC0, so no attribution is legally required for it; it is listed for transparency.

## Manual overrides (not from a source file)

All of these are listed in `generator/build.py` (constants at the top) and can be reviewed there:

* Names and codes of the three BiH entities (Federacija BiH, Republika Srpska, Brcko Distrikt) and of the three
  Serbian areas (Vojvodina, Centralna Srbija, Kosovo i Metohija).
* Serbian names of the 25 Serbian districts (`RS_OKRUZI`), keyed by the GeoNames English names.
* `BA_CANTON_OVERRIDES` / Mostar and Sarajevo canton links (upstream does not link them).
* Phone code of Kosovo (`+383`), because GeoNames `countryInfo.txt` leaves it empty.

## Known data gaps (not invented)

* Postal codes: no licensed source for BA, ME and Kosovo; those fields are empty.
* Slovenian statistical regions (`regije`): neither GeoNames nor Wikidata carries the municipality -> region
  relationship reliably, so Slovenian cities are linked to their municipality (obcina) only.
* Kosovo i Metohija: the Serbian districts (okrug) of the area are not modelled; cities are linked to their
  municipality (opstina) under the area `kim`.
* Cyrillic names that no source provides are transliterated from the Latin name (BA, RS, ME only) and flagged
  `name_cyr_src = transliteration`. Treat them as machine-generated.
