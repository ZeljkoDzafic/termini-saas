<?php

declare(strict_types=1);

namespace App\Domain\Directory\Geo;

use App\Domain\Directory\Languages\Transliterator;
use App\Models\City;
use App\Models\Country;
use App\Support\Geo\GeoService;
use Illuminate\Support\Facades\Schema;

/**
 * Citanje geo sifarnika (`cities`/`countries`, migracija 0001_01_01_000016) za autocomplete i
 * filtere.
 *
 * PRODUKTNO PRAVILO koje ova klasa mora garantovati: sifarnik je PREDLOG, ne ogranicenje. Zato
 * search() za grad koji nije u sifarniku vraca PRAZNU listu i NIKAD ne baca izuzetak — pozivalac
 * (Filament forma, javni filter) tada prosto koristi slobodan unos korisnika. Svaka varijanta u
 * kojoj bi nepoznat grad bio greska je krsenje produktnog zahtjeva "na kraju to mora moci biti
 * bilo koji grad, bilo koja drzava".
 *
 * Transliteracija ide u OBA smjera preko App\Domain\Directory\Languages\Transliterator::
 * normalize() (FR-011, LANGUAGES-I18N.md "Transliteracija za pretragu", isti zahtjev kao T502):
 *  - cirilicni upit "Бања Лука" se normalizuje u "banja luka" i poklapa sa predracunatim
 *    `name_ascii`;
 *  - latinicni upit sa dijakritikom "Bihać" se normalizuje u "bihac" i takodje poklapa;
 *  - upit koji je vec kanonski ("banja luka") prolazi nepromijenjen.
 *
 * Dodatno se pretrazuju i VRIJEDNOSTI `name_localized` (jsonb) — one hvataju varijante koje
 * transliteracija ne moze izvesti jer nisu isti korijen rijeci (npr. "Белград" (mk) prema
 * "Beograd", "Скопље" (sr) prema "Скопје" (mk)). Namjerno `jsonb_each_text(...).value`, a ne
 * `name_localized::text` — cast na tekst bi ukljucio i KLJUCEVE ("sr", "mk", "en"), pa bi upit
 * "en" lazno pogodio svaki grad u bazi.
 *
 * Ovdje NEMA tenant scope-a i to je ispravno: sifarnik je globalna referentna tabela bez
 * `organization_id` (kao `public_holidays`), nije pod RLS-om i cita ga i anonimni posjetilac
 * javnog direktorijuma.
 */
final readonly class CityLookup
{
    /** Autocomplete lista duza od ovoga se ne cita — korisnik je ne skenira, samo je skupa. */
    public const int DEFAULT_LIMIT = 10;

    public const int MAX_LIMIT = 50;

    public function __construct(
        private Transliterator $transliterator = new Transliterator,
    ) {}

    /**
     * Gradovi iz sifarnika koji odgovaraju upitu. Prazan upit vraca najvece gradove (korisno kao
     * pocetni sadrzaj datalist-a), nepoznat grad vraca praznu listu — nikad izuzetak.
     *
     * @return list<City>
     */
    public function search(string $term, ?string $countryCode = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));

        $query = City::query()->where('active', true);

        $country = $this->normalizeCountryCode($countryCode);

        if ($country !== null) {
            $query->where('country_code', $country);
        }

        $normalized = $this->transliterator->normalize($term);

        if ($normalized !== '') {
            $normalizedLike = '%'.$this->escapeLike($normalized).'%';
            $rawLike = '%'.$this->escapeLike(mb_strtolower(trim($term))).'%';

            // Jedan whereRaw umjesto ugnijezdjenog closure-a: tri uslova su jedna logicka grupa
            // (isti pojam, tri pisma) i ovako je OR grupisanje eksplicitno u SQL-u.
            $query->whereRaw(
                '(cities.name_ascii LIKE ? OR lower(cities.name) LIKE ? OR EXISTS ('
                .'SELECT 1 FROM jsonb_each_text(cities.name_localized) AS variant WHERE lower(variant.value) LIKE ?'
                .'))',
                [$normalizedLike, $rawLike, $rawLike],
            );

            // Relevantnost: tacno poklapanje kanonskog kljuca, pa pocetak naziva, pa bilo gdje u
            // nazivu; unutar istog nivoa veci grad prvo (populacija je tie-breaker, ne rang sam
            // za sebe). NULLS LAST jer populacija smije biti nepoznata.
            $query->orderByRaw(
                'CASE WHEN cities.name_ascii = ? THEN 0 WHEN cities.name_ascii LIKE ? THEN 1 ELSE 2 END',
                [$normalized, $this->escapeLike($normalized).'%'],
            );
        }

        $query->orderByRaw('cities.population DESC NULLS LAST')->orderBy('cities.name');

        return array_values($query->limit($limit)->get()->all());
    }

    /**
     * Nazivi za autocomplete/datalist. Vraca `name` (latinicni oblik sa dijakritikom) jer se
     * upravo ta vrijednost upisuje u slobodno polje `locations.city` — vidi KONVENCIJA PISMA u
     * Database\Seeders\GeoReferenceSeeder.
     *
     * @return list<string>
     */
    public function suggestNames(string $term, ?string $countryCode = null, int $limit = self::DEFAULT_LIMIT): array
    {
        // Bez array_values(): search() vraca listu, a array_map nad jednim nizom cuva kljuceve — pa je
        // rezultat vec list<string> i preindeksiranje ne bi imalo nikakav efekat.
        $names = array_map(
            static fn (City $city): string => $city->name,
            $this->search($term, $countryCode, $limit),
        );

        // Shared geo list (App\Support\Geo): fills the suggestion list up to $limit with cities the older catalogue lacks.
        // Only a suggestion: the field stays free text.
        if (count($names) < $limit && Schema::hasTable('geo_cities')) {
            $seen = array_map(fn (string $n): string => $this->transliterator->normalize($n), $names);
            foreach (app(GeoService::class)->searchCities($term, $countryCode, min($limit, 20)) as $geo) {
                $key = $this->transliterator->normalize($geo['name']);
                if (! in_array($key, $seen, true) && count($names) < $limit) {
                    $names[] = $geo['name'];
                    $seen[] = $key;
                }
            }
        }

        return $names;
    }

    /**
     * Grad iz sifarnika koji je TACNO isti pojam kao uneseni tekst (bez obzira na pismo i
     * dijakritike), ili `null` ako ga nema. `null` je legitiman ishod, ne greska — lokacija tada
     * ostaje na slobodnom unosu.
     */
    public function matchExact(string $term, ?string $countryCode = null): ?City
    {
        $normalized = $this->transliterator->normalize($term);

        if ($normalized === '') {
            return null;
        }

        $query = City::query()->where('name_ascii', $normalized);

        $country = $this->normalizeCountryCode($countryCode);

        if ($country !== null) {
            $query->where('country_code', $country);
        }

        return $query->orderByRaw('cities.population DESC NULLS LAST')->first();
    }

    /**
     * Drzave iz sifarnika, fokus trziste (`primary_market`) prvo. To je REDOSLIJED PRIKAZA, ne
     * dozvola — drzava izvan liste ostaje unosiva jer `locations.country_code` nema FK.
     *
     * @return list<Country>
     */
    public function countries(bool $onlyActive = true): array
    {
        $query = Country::query();

        if ($onlyActive) {
            $query->where('active', true);
        }

        return array_values(
            $query->orderByRaw('primary_market DESC')->orderBy('name')->get()->all(),
        );
    }

    /**
     * Opcije za Select — `code => lokalizovan naziv`, fokus trziste prvo. PHP asocijativni niz
     * cuva redoslijed umetanja, pa je "primary_market prvo" ocuvano i u UI-u.
     *
     * @return array<string, string>
     */
    public function countryOptions(?string $locale = null, bool $onlyActive = true): array
    {
        $locale = $locale ?? app()->getLocale();

        $options = [];

        foreach ($this->countries($onlyActive) as $country) {
            $options[$country->code] = $country->localizedName($locale);
        }

        return $options;
    }

    private function normalizeCountryCode(?string $countryCode): ?string
    {
        if ($countryCode === null) {
            return null;
        }

        $trimmed = trim($countryCode);

        return $trimmed === '' ? null : mb_strtoupper($trimmed);
    }

    /**
     * `%`, `_` i `\` u korisnickom unosu su LIKE metaznakovi — bez escape-a bi upit "_" vratio
     * svaki grad, a to je tiha greska u autocomplete-u, ne bezbjednosni problem (bindingi i dalje
     * stite od injekcije).
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
