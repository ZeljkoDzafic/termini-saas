<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Directory\Languages\Transliterator;
use App\Models\City;
use App\Models\Country;
use Illuminate\Database\Seeder;

/**
 * Geo sifarnik (migracija 0001_01_01_000016, grupa 5) — drzave i gradovi regiona kao PODATAK,
 * nikad hardkodovana lista u kodu (isti obrazac kao PublicHolidaySeeder za praznike).
 *
 * PRODUKTNO PRAVILO koje ovaj seeder NE smije prekrsiti: sifarnik je predlog/autocomplete i
 * osnova filtera, NIKAD ogranicenje. `locations.city` i `locations.country_code` namjerno nemaju
 * FK na `cities`/`countries`, pa grad ili drzava koji nisu u ovoj listi moraju i dalje biti
 * unosivi. Dokaz je test Tests\Feature\Directory\GeoReferenceTest.
 *
 * KONVENCIJA PISMA (vazna za ispravnost, ne kozmetika): `name` je uvijek LATINICNI oblik sa
 * dijakritikom. Razlog je sto autocomplete predlaze upravo `name` u slobodno tekstualno polje
 * `locations.city`, a App\Domain\Directory\Search\PracticeSearchService cirilicni upit
 * transliterise U LATINICU prije `ILIKE` poredjenja (vidi komentar tamo) — cirilicni `name` bi
 * zavrsio u `locations.city` i pretraga ga nikad ne bi nasla. Cirilicne i ostale varijante zive u
 * `name_localized`, a `name_ascii` je kanonski kljuc bez dijakritike.
 *
 * `name_ascii` se NE racuna rucno — koristi se App\Domain\Directory\Languages\Transliterator::
 * normalize(), isti kanonski kljuc koji pretraga koristi za korisnicki unos (FR-011). Dvije
 * implementacije transliteracije bi se razisle i pretraga bi tiho prestala da nalazi gradove.
 *
 * Koordinate su javni geografski podatak o GRADU — ADR-0009 (zabrana persistovanja koordinata
 * pacijenta) se ne primjenjuje, isto kao ni na `locations.latitude`. Populacije su priblizne i
 * sluze SAMO kao tie-breaker u sortiranju predloga, nikad kao statisticki podatak.
 */
final class GeoReferenceSeeder extends Seeder
{
    /** ISO 3166-2:BA — Federacija Bosne i Hercegovine. */
    private const string BA_FBIH = 'BA-BIH';

    /** ISO 3166-2:BA — Republika Srpska. */
    private const string BA_SRP = 'BA-SRP';

    /** ISO 3166-2:BA — Brcko distrikt. */
    private const string BA_BRC = 'BA-BRC';

    public function run(): void
    {
        $transliterator = new Transliterator;

        foreach ($this->countries() as $country) {
            Country::query()->updateOrCreate(
                ['code' => $country['code']],
                [
                    'name' => $country['name'],
                    'name_localized' => $country['name_localized'],
                    'calling_code' => $country['calling_code'],
                    'currency_code' => $country['currency_code'],
                    'default_timezone' => $country['default_timezone'],
                    'primary_market' => $country['primary_market'],
                    'active' => true,
                ],
            );
        }

        foreach ($this->cities() as $city) {
            // UNIQUE (country_code, name) — updateOrCreate cini seeder idempotentnim (ponovno
            // pokretanje ne duplira redove, samo osvjezava atribute).
            City::query()->updateOrCreate(
                [
                    'country_code' => $city['country_code'],
                    'name' => $city['name'],
                ],
                [
                    'subdivision_code' => $city['subdivision_code'] ?? null,
                    'name_ascii' => $transliterator->normalize($city['name']),
                    'name_localized' => $city['name_localized'] ?? [],
                    'latitude' => $city['latitude'],
                    'longitude' => $city['longitude'],
                    'population' => $city['population'],
                    'active' => true,
                ],
            );
        }

        $this->deaktivirajIzbacene();
    }

    /**
     * Gasi sifarnicke unose koje lista vise ne sadrzi.
     *
     * `updateOrCreate` je idempotentan samo u jednom smjeru — dodaje i osvjezava, ali nikad ne
     * uklanja. Bez ovoga bi svaka baza seedovana PRIJE izbacivanja neke drzave i dalje nudila tu
     * drzavu u biracu, a nova baza ne bi: isti kod, dva razlicita sifarnika.
     *
     * Gasi se (`active = false`), ne brise: `locations.country_code` i `cities` nemaju FK na
     * `countries`, pa bi DELETE tiho ostavio lokacije da pokazuju na nepostojeci kod. Ugaseni red
     * ispada iz birana, a postojeci podaci ostaju citljivi i odluka je reverzibilna.
     */
    private function deaktivirajIzbacene(): void
    {
        $zadrzani = array_column($this->countries(), 'code');

        Country::query()->whereNotIn('code', $zadrzani)->update(['active' => false]);
        City::query()->whereNotIn('country_code', $zadrzani)->update(['active' => false]);
    }

    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     name_localized: array<string, string>,
     *     calling_code: string,
     *     currency_code: string,
     *     default_timezone: string,
     *     primary_market: bool,
     * }>
     */
    private function countries(): array
    {
        return [
            // — Fokus trziste: drzave bivse Jugoslavije (primary_market = true). To je iskljucivo
            //   redoslijed prikaza u UI-u, ne dozvola: nista ne brani unos drzave izvan liste. —
            [
                'code' => 'BA',
                'name' => 'Bosna i Hercegovina',
                'name_localized' => [
                    'bs' => 'Bosna i Hercegovina',
                    'sr' => 'Босна и Херцеговина',
                    'hr' => 'Bosna i Hercegovina',
                    'sl' => 'Bosna in Hercegovina',
                    'mk' => 'Босна и Херцеговина',
                    'en' => 'Bosnia and Herzegovina',
                ],
                'calling_code' => '+387',
                'currency_code' => 'BAM',
                'default_timezone' => 'Europe/Sarajevo',
                'primary_market' => true,
            ],
            [
                'code' => 'RS',
                'name' => 'Srbija',
                'name_localized' => [
                    'bs' => 'Srbija',
                    'sr' => 'Србија',
                    'hr' => 'Srbija',
                    'sl' => 'Srbija',
                    'mk' => 'Србија',
                    'en' => 'Serbia',
                ],
                'calling_code' => '+381',
                'currency_code' => 'RSD',
                'default_timezone' => 'Europe/Belgrade',
                'primary_market' => true,
            ],
            [
                'code' => 'HR',
                'name' => 'Hrvatska',
                'name_localized' => [
                    'bs' => 'Hrvatska',
                    'sr' => 'Хрватска',
                    'hr' => 'Hrvatska',
                    'sl' => 'Hrvaška',
                    'mk' => 'Хрватска',
                    'en' => 'Croatia',
                ],
                'calling_code' => '+385',
                'currency_code' => 'EUR',
                'default_timezone' => 'Europe/Zagreb',
                'primary_market' => true,
            ],
            [
                'code' => 'ME',
                'name' => 'Crna Gora',
                'name_localized' => [
                    'bs' => 'Crna Gora',
                    'sr' => 'Црна Гора',
                    'hr' => 'Crna Gora',
                    'sl' => 'Črna gora',
                    'mk' => 'Црна Гора',
                    'en' => 'Montenegro',
                ],
                'calling_code' => '+382',
                'currency_code' => 'EUR',
                'default_timezone' => 'Europe/Podgorica',
                'primary_market' => true,
            ],
            [
                'code' => 'MK',
                'name' => 'Severna Makedonija',
                'name_localized' => [
                    'bs' => 'Sjeverna Makedonija',
                    'sr' => 'Северна Македонија',
                    'hr' => 'Sjeverna Makedonija',
                    'sl' => 'Severna Makedonija',
                    'mk' => 'Северна Македонија',
                    'en' => 'North Macedonia',
                ],
                'calling_code' => '+389',
                'currency_code' => 'MKD',
                'default_timezone' => 'Europe/Skopje',
                'primary_market' => true,
            ],
            [
                'code' => 'SI',
                'name' => 'Slovenija',
                'name_localized' => [
                    'bs' => 'Slovenija',
                    'sr' => 'Словенија',
                    'hr' => 'Slovenija',
                    'sl' => 'Slovenija',
                    'mk' => 'Словенија',
                    'en' => 'Slovenia',
                ],
                'calling_code' => '+386',
                'currency_code' => 'EUR',
                'default_timezone' => 'Europe/Ljubljana',
                'primary_market' => true,
            ],
            // Kosovo (XK) je NAMJERNO izostavljeno iz sifarnika — proizvodna odluka vlasnika
            // (2026-08-17): Srbija i Bosna i Hercegovina, dva primarna trzista platforme, ne
            // priznaju nezavisnost, pa ponudjena stavka u biracu drzave nije neutralna prema
            // korisnicima na tim trzistima.
            //
            // Ovo je odluka o SADRZAJU SIFARNIKA, ne tehnicko ogranicenje: `locations.country_code`
            // nema FK na `countries` (vidi migraciju 0001_01_01_000016), pa lokacija sa bilo kojim
            // kodom i dalje moze postojati u bazi — samo se kod ne nudi u biracu. Ako se odluka
            // ikad promijeni, vraca se jedan unos ovdje i deaktivacija ispod.
            //
            // `deaktivirajIzbacene()` gasi red koji je RANIJA verzija seedera vec upisala:
            // updateOrCreate ne brise redove koje lista vise ne pominje, pa bi bez toga Kosovo
            // ostalo u biracu na svakoj bazi seedovanoj prije ove izmjene.

            // — Susjedi (primary_market = false): dijaspora i pogranicni pacijenti su realnost,
            //   pa se biraju kao drzava organizacije/lokacije i kao filter, samo nize u listi. —
            [
                'code' => 'AT',
                'name' => 'Österreich',
                'name_localized' => [
                    'bs' => 'Austrija',
                    'sr' => 'Аустрија',
                    'hr' => 'Austrija',
                    'sl' => 'Avstrija',
                    'mk' => 'Австрија',
                    'en' => 'Austria',
                ],
                'calling_code' => '+43',
                'currency_code' => 'EUR',
                'default_timezone' => 'Europe/Vienna',
                'primary_market' => false,
            ],
            [
                'code' => 'DE',
                'name' => 'Deutschland',
                'name_localized' => [
                    'bs' => 'Njemačka',
                    'sr' => 'Немачка',
                    'hr' => 'Njemačka',
                    'sl' => 'Nemčija',
                    'mk' => 'Германија',
                    'en' => 'Germany',
                ],
                'calling_code' => '+49',
                'currency_code' => 'EUR',
                'default_timezone' => 'Europe/Berlin',
                'primary_market' => false,
            ],
            [
                'code' => 'IT',
                'name' => 'Italia',
                'name_localized' => [
                    'bs' => 'Italija',
                    'sr' => 'Италија',
                    'hr' => 'Italija',
                    'sl' => 'Italija',
                    'mk' => 'Италија',
                    'en' => 'Italy',
                ],
                'calling_code' => '+39',
                'currency_code' => 'EUR',
                'default_timezone' => 'Europe/Rome',
                'primary_market' => false,
            ],
            [
                'code' => 'HU',
                'name' => 'Magyarország',
                'name_localized' => [
                    'bs' => 'Mađarska',
                    'sr' => 'Мађарска',
                    'hr' => 'Mađarska',
                    'sl' => 'Madžarska',
                    'mk' => 'Унгарија',
                    'en' => 'Hungary',
                ],
                'calling_code' => '+36',
                'currency_code' => 'HUF',
                'default_timezone' => 'Europe/Budapest',
                'primary_market' => false,
            ],
        ];
    }

    /**
     * Koordinate su priblizne (centar grada, ~3 decimale tacnosti je dovoljno za predlog i
     * pocetni pin karte); geokodiranje konkretne adrese ostaje posao
     * App\Domain\Directory\Geocoding\GeocodingService.
     *
     * @return list<array{
     *     country_code: string,
     *     name: string,
     *     subdivision_code?: string,
     *     name_localized?: array<string, string>,
     *     latitude: float,
     *     longitude: float,
     *     population: int,
     * }>
     */
    private function cities(): array
    {
        return [
            // ——— Bosna i Hercegovina ———
            // subdivision_code je OBAVEZAN za BiH: fiskalna jurisdikcija je entitetska, ne
            // drzavna (migracija 000016, grupa 4), a PublicHolidayResolver razlikuje entitetske
            // praznike (PublicHolidaySeeder). Grad bez entiteta bi u obje funkcije bio rupa.
            ['country_code' => 'BA', 'name' => 'Sarajevo', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Сарајево', 'mk' => 'Сараево', 'en' => 'Sarajevo'], 'latitude' => 43.8563, 'longitude' => 18.4131, 'population' => 275000],
            ['country_code' => 'BA', 'name' => 'Banja Luka', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Бања Лука', 'mk' => 'Бања Лука', 'en' => 'Banja Luka'], 'latitude' => 44.7722, 'longitude' => 17.1910, 'population' => 185000],
            ['country_code' => 'BA', 'name' => 'Tuzla', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Тузла', 'en' => 'Tuzla'], 'latitude' => 44.5382, 'longitude' => 18.6761, 'population' => 110000],
            ['country_code' => 'BA', 'name' => 'Zenica', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Зеница', 'en' => 'Zenica'], 'latitude' => 44.2039, 'longitude' => 17.9078, 'population' => 110000],
            ['country_code' => 'BA', 'name' => 'Mostar', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Мостар', 'en' => 'Mostar'], 'latitude' => 43.3438, 'longitude' => 17.8078, 'population' => 105000],
            ['country_code' => 'BA', 'name' => 'Bijeljina', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Бијељина', 'en' => 'Bijeljina'], 'latitude' => 44.7589, 'longitude' => 19.2144, 'population' => 107000],
            // Brcko distrikt je treca jedinica, ni FBiH ni RS — vlastiti ISO 3166-2 kod.
            ['country_code' => 'BA', 'name' => 'Brčko', 'subdivision_code' => self::BA_BRC, 'name_localized' => ['sr' => 'Брчко', 'en' => 'Brcko'], 'latitude' => 44.8694, 'longitude' => 18.8106, 'population' => 83000],
            ['country_code' => 'BA', 'name' => 'Prijedor', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Приједор', 'en' => 'Prijedor'], 'latitude' => 44.9797, 'longitude' => 16.7133, 'population' => 80000],
            ['country_code' => 'BA', 'name' => 'Trebinje', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Требиње', 'en' => 'Trebinje'], 'latitude' => 42.7113, 'longitude' => 18.3444, 'population' => 31000],
            ['country_code' => 'BA', 'name' => 'Doboj', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Добој', 'en' => 'Doboj'], 'latitude' => 44.7300, 'longitude' => 18.0872, 'population' => 71000],
            ['country_code' => 'BA', 'name' => 'Bihać', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Бихаћ', 'en' => 'Bihac'], 'latitude' => 44.8169, 'longitude' => 15.8708, 'population' => 56000],
            ['country_code' => 'BA', 'name' => 'Travnik', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Травник', 'en' => 'Travnik'], 'latitude' => 44.2264, 'longitude' => 17.6656, 'population' => 53000],
            ['country_code' => 'BA', 'name' => 'Livno', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Ливно', 'en' => 'Livno'], 'latitude' => 43.8269, 'longitude' => 17.0078, 'population' => 34000],
            ['country_code' => 'BA', 'name' => 'Goražde', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Горажде', 'en' => 'Gorazde'], 'latitude' => 43.6667, 'longitude' => 18.9764, 'population' => 22000],
            ['country_code' => 'BA', 'name' => 'Zvornik', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Зворник', 'en' => 'Zvornik'], 'latitude' => 44.3861, 'longitude' => 19.1022, 'population' => 54000],
            ['country_code' => 'BA', 'name' => 'Cazin', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Цазин', 'en' => 'Cazin'], 'latitude' => 44.9678, 'longitude' => 15.9433, 'population' => 66000],
            ['country_code' => 'BA', 'name' => 'Gračanica', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Грачаница', 'en' => 'Gracanica'], 'latitude' => 44.7033, 'longitude' => 18.3103, 'population' => 45000],
            ['country_code' => 'BA', 'name' => 'Sanski Most', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Сански Мост', 'en' => 'Sanski Most'], 'latitude' => 44.7669, 'longitude' => 16.6672, 'population' => 41000],
            ['country_code' => 'BA', 'name' => 'Visoko', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Високо', 'en' => 'Visoko'], 'latitude' => 43.9889, 'longitude' => 18.1786, 'population' => 41000],
            ['country_code' => 'BA', 'name' => 'Široki Brijeg', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Широки Бријег', 'en' => 'Siroki Brijeg'], 'latitude' => 43.3831, 'longitude' => 17.5942, 'population' => 29000],
            ['country_code' => 'BA', 'name' => 'Konjic', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Коњиц', 'en' => 'Konjic'], 'latitude' => 43.6522, 'longitude' => 17.9614, 'population' => 26000],
            ['country_code' => 'BA', 'name' => 'Jajce', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Јајце', 'en' => 'Jajce'], 'latitude' => 44.3417, 'longitude' => 17.2703, 'population' => 27000],
            ['country_code' => 'BA', 'name' => 'Orašje', 'subdivision_code' => self::BA_FBIH, 'name_localized' => ['sr' => 'Орашје', 'en' => 'Orasje'], 'latitude' => 45.0378, 'longitude' => 18.6947, 'population' => 19000],
            ['country_code' => 'BA', 'name' => 'Gradiška', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Градишка', 'en' => 'Gradiska'], 'latitude' => 45.1447, 'longitude' => 17.2547, 'population' => 51000],
            ['country_code' => 'BA', 'name' => 'Mrkonjić Grad', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Мркоњић Град', 'en' => 'Mrkonjic Grad'], 'latitude' => 44.4161, 'longitude' => 17.0847, 'population' => 16000],
            ['country_code' => 'BA', 'name' => 'Foča', 'subdivision_code' => self::BA_SRP, 'name_localized' => ['sr' => 'Фоча', 'en' => 'Foca'], 'latitude' => 43.5061, 'longitude' => 18.7783, 'population' => 18000],

            // ——— Srbija ———
            ['country_code' => 'RS', 'name' => 'Beograd', 'name_localized' => ['sr' => 'Београд', 'mk' => 'Белград', 'en' => 'Belgrade'], 'latitude' => 44.8125, 'longitude' => 20.4612, 'population' => 1197000],
            ['country_code' => 'RS', 'name' => 'Novi Sad', 'name_localized' => ['sr' => 'Нови Сад', 'mk' => 'Нови Сад', 'en' => 'Novi Sad'], 'latitude' => 45.2671, 'longitude' => 19.8335, 'population' => 277000],
            ['country_code' => 'RS', 'name' => 'Niš', 'name_localized' => ['sr' => 'Ниш', 'en' => 'Nis'], 'latitude' => 43.3209, 'longitude' => 21.8958, 'population' => 183000],
            ['country_code' => 'RS', 'name' => 'Kragujevac', 'name_localized' => ['sr' => 'Крагујевац', 'en' => 'Kragujevac'], 'latitude' => 44.0142, 'longitude' => 20.9394, 'population' => 150000],
            ['country_code' => 'RS', 'name' => 'Subotica', 'name_localized' => ['sr' => 'Суботица', 'en' => 'Subotica'], 'latitude' => 46.1000, 'longitude' => 19.6650, 'population' => 95000],
            ['country_code' => 'RS', 'name' => 'Zrenjanin', 'name_localized' => ['sr' => 'Зрењанин', 'en' => 'Zrenjanin'], 'latitude' => 45.3836, 'longitude' => 20.3819, 'population' => 68000],
            ['country_code' => 'RS', 'name' => 'Pančevo', 'name_localized' => ['sr' => 'Панчево', 'en' => 'Pancevo'], 'latitude' => 44.8708, 'longitude' => 20.6403, 'population' => 73000],
            ['country_code' => 'RS', 'name' => 'Čačak', 'name_localized' => ['sr' => 'Чачак', 'en' => 'Cacak'], 'latitude' => 43.8914, 'longitude' => 20.3497, 'population' => 71000],
            ['country_code' => 'RS', 'name' => 'Novi Pazar', 'name_localized' => ['sr' => 'Нови Пазар', 'en' => 'Novi Pazar'], 'latitude' => 43.1367, 'longitude' => 20.5122, 'population' => 66000],
            ['country_code' => 'RS', 'name' => 'Leskovac', 'name_localized' => ['sr' => 'Лесковац', 'en' => 'Leskovac'], 'latitude' => 42.9981, 'longitude' => 21.9461, 'population' => 60000],
            ['country_code' => 'RS', 'name' => 'Kraljevo', 'name_localized' => ['sr' => 'Краљево', 'en' => 'Kraljevo'], 'latitude' => 43.7258, 'longitude' => 20.6894, 'population' => 64000],
            ['country_code' => 'RS', 'name' => 'Smederevo', 'name_localized' => ['sr' => 'Смедерево', 'en' => 'Smederevo'], 'latitude' => 44.6633, 'longitude' => 20.9289, 'population' => 64000],
            ['country_code' => 'RS', 'name' => 'Valjevo', 'name_localized' => ['sr' => 'Ваљево', 'en' => 'Valjevo'], 'latitude' => 44.2708, 'longitude' => 19.8908, 'population' => 59000],
            ['country_code' => 'RS', 'name' => 'Užice', 'name_localized' => ['sr' => 'Ужице', 'en' => 'Uzice'], 'latitude' => 43.8586, 'longitude' => 19.8486, 'population' => 59000],
            ['country_code' => 'RS', 'name' => 'Sombor', 'name_localized' => ['sr' => 'Сомбор', 'en' => 'Sombor'], 'latitude' => 45.7742, 'longitude' => 19.1122, 'population' => 47000],

            // ——— Hrvatska ———
            ['country_code' => 'HR', 'name' => 'Zagreb', 'name_localized' => ['sr' => 'Загреб', 'mk' => 'Загреб', 'en' => 'Zagreb'], 'latitude' => 45.8150, 'longitude' => 15.9819, 'population' => 767000],
            ['country_code' => 'HR', 'name' => 'Split', 'name_localized' => ['sr' => 'Сплит', 'en' => 'Split'], 'latitude' => 43.5081, 'longitude' => 16.4402, 'population' => 161000],
            ['country_code' => 'HR', 'name' => 'Rijeka', 'name_localized' => ['sr' => 'Ријека', 'en' => 'Rijeka'], 'latitude' => 45.3271, 'longitude' => 14.4422, 'population' => 108000],
            ['country_code' => 'HR', 'name' => 'Osijek', 'name_localized' => ['sr' => 'Осијек', 'en' => 'Osijek'], 'latitude' => 45.5550, 'longitude' => 18.6955, 'population' => 96000],
            ['country_code' => 'HR', 'name' => 'Zadar', 'name_localized' => ['sr' => 'Задар', 'en' => 'Zadar'], 'latitude' => 44.1194, 'longitude' => 15.2314, 'population' => 71000],
            ['country_code' => 'HR', 'name' => 'Slavonski Brod', 'name_localized' => ['sr' => 'Славонски Брод', 'en' => 'Slavonski Brod'], 'latitude' => 45.1603, 'longitude' => 18.0156, 'population' => 53000],
            ['country_code' => 'HR', 'name' => 'Pula', 'name_localized' => ['sr' => 'Пула', 'en' => 'Pula'], 'latitude' => 44.8666, 'longitude' => 13.8496, 'population' => 52000],
            ['country_code' => 'HR', 'name' => 'Dubrovnik', 'name_localized' => ['sr' => 'Дубровник', 'en' => 'Dubrovnik'], 'latitude' => 42.6507, 'longitude' => 18.0944, 'population' => 41000],
            ['country_code' => 'HR', 'name' => 'Karlovac', 'name_localized' => ['sr' => 'Карловац', 'en' => 'Karlovac'], 'latitude' => 45.4870, 'longitude' => 15.5478, 'population' => 49000],
            ['country_code' => 'HR', 'name' => 'Varaždin', 'name_localized' => ['sr' => 'Вараждин', 'en' => 'Varazdin'], 'latitude' => 46.3057, 'longitude' => 16.3366, 'population' => 46000],
            ['country_code' => 'HR', 'name' => 'Šibenik', 'name_localized' => ['sr' => 'Шибеник', 'en' => 'Sibenik'], 'latitude' => 43.7350, 'longitude' => 15.8952, 'population' => 34000],
            ['country_code' => 'HR', 'name' => 'Sisak', 'name_localized' => ['sr' => 'Сисак', 'en' => 'Sisak'], 'latitude' => 45.4658, 'longitude' => 16.3733, 'population' => 40000],
            ['country_code' => 'HR', 'name' => 'Vinkovci', 'name_localized' => ['sr' => 'Винковци', 'en' => 'Vinkovci'], 'latitude' => 45.2881, 'longitude' => 18.8047, 'population' => 31000],

            // ——— Crna Gora ———
            ['country_code' => 'ME', 'name' => 'Podgorica', 'name_localized' => ['sr' => 'Подгорица', 'mk' => 'Подгорица', 'en' => 'Podgorica'], 'latitude' => 42.4304, 'longitude' => 19.2594, 'population' => 150000],
            ['country_code' => 'ME', 'name' => 'Nikšić', 'name_localized' => ['sr' => 'Никшић', 'en' => 'Niksic'], 'latitude' => 42.7731, 'longitude' => 18.9445, 'population' => 57000],
            ['country_code' => 'ME', 'name' => 'Herceg Novi', 'name_localized' => ['sr' => 'Херцег Нови', 'en' => 'Herceg Novi'], 'latitude' => 42.4531, 'longitude' => 18.5375, 'population' => 19000],
            ['country_code' => 'ME', 'name' => 'Bar', 'name_localized' => ['sr' => 'Бар', 'en' => 'Bar'], 'latitude' => 42.0937, 'longitude' => 19.0994, 'population' => 17000],
            ['country_code' => 'ME', 'name' => 'Budva', 'name_localized' => ['sr' => 'Будва', 'en' => 'Budva'], 'latitude' => 42.2864, 'longitude' => 18.8400, 'population' => 14000],
            ['country_code' => 'ME', 'name' => 'Bijelo Polje', 'name_localized' => ['sr' => 'Бијело Поље', 'en' => 'Bijelo Polje'], 'latitude' => 42.5111, 'longitude' => 19.7480, 'population' => 15000],
            ['country_code' => 'ME', 'name' => 'Cetinje', 'name_localized' => ['sr' => 'Цетиње', 'en' => 'Cetinje'], 'latitude' => 42.3931, 'longitude' => 18.9116, 'population' => 14000],
            ['country_code' => 'ME', 'name' => 'Pljevlja', 'name_localized' => ['sr' => 'Пљевља', 'en' => 'Pljevlja'], 'latitude' => 43.3567, 'longitude' => 19.3583, 'population' => 19000],
            ['country_code' => 'ME', 'name' => 'Berane', 'name_localized' => ['sr' => 'Беране', 'en' => 'Berane'], 'latitude' => 42.8425, 'longitude' => 19.8725, 'population' => 11000],
            ['country_code' => 'ME', 'name' => 'Ulcinj', 'name_localized' => ['sr' => 'Улцињ', 'en' => 'Ulcinj'], 'latitude' => 41.9294, 'longitude' => 19.2247, 'population' => 11000],

            // ——— Severna Makedonija ———
            // `name` je latinicni oblik i za MK gradove (vidi KONVENCIJA PISMA u docblocku klase);
            // makedonska cirilica je zvanicni oblik i zivi u `name_localized['mk']`.
            ['country_code' => 'MK', 'name' => 'Skopje', 'name_localized' => ['mk' => 'Скопје', 'sr' => 'Скопље', 'en' => 'Skopje'], 'latitude' => 41.9973, 'longitude' => 21.4280, 'population' => 526000],
            ['country_code' => 'MK', 'name' => 'Bitola', 'name_localized' => ['mk' => 'Битола', 'sr' => 'Битола', 'en' => 'Bitola'], 'latitude' => 41.0297, 'longitude' => 21.3292, 'population' => 74000],
            ['country_code' => 'MK', 'name' => 'Kumanovo', 'name_localized' => ['mk' => 'Куманово', 'sr' => 'Куманово', 'en' => 'Kumanovo'], 'latitude' => 42.1322, 'longitude' => 21.7144, 'population' => 70000],
            ['country_code' => 'MK', 'name' => 'Prilep', 'name_localized' => ['mk' => 'Прилеп', 'sr' => 'Прилеп', 'en' => 'Prilep'], 'latitude' => 41.3464, 'longitude' => 21.5544, 'population' => 66000],
            ['country_code' => 'MK', 'name' => 'Tetovo', 'name_localized' => ['mk' => 'Тетово', 'sr' => 'Тетово', 'en' => 'Tetovo'], 'latitude' => 42.0106, 'longitude' => 20.9714, 'population' => 53000],
            ['country_code' => 'MK', 'name' => 'Ohrid', 'name_localized' => ['mk' => 'Охрид', 'sr' => 'Охрид', 'en' => 'Ohrid'], 'latitude' => 41.1231, 'longitude' => 20.8016, 'population' => 42000],
            ['country_code' => 'MK', 'name' => 'Veles', 'name_localized' => ['mk' => 'Велес', 'sr' => 'Велес', 'en' => 'Veles'], 'latitude' => 41.7153, 'longitude' => 21.7753, 'population' => 44000],
            ['country_code' => 'MK', 'name' => 'Štip', 'name_localized' => ['mk' => 'Штип', 'sr' => 'Штип', 'en' => 'Stip'], 'latitude' => 41.7358, 'longitude' => 22.1914, 'population' => 43000],
            ['country_code' => 'MK', 'name' => 'Strumica', 'name_localized' => ['mk' => 'Струмица', 'sr' => 'Струмица', 'en' => 'Strumica'], 'latitude' => 41.4375, 'longitude' => 22.6431, 'population' => 35000],
            ['country_code' => 'MK', 'name' => 'Gostivar', 'name_localized' => ['mk' => 'Гостивар', 'sr' => 'Гостивар', 'en' => 'Gostivar'], 'latitude' => 41.7969, 'longitude' => 20.9086, 'population' => 36000],

            // ——— Slovenija ———
            ['country_code' => 'SI', 'name' => 'Ljubljana', 'name_localized' => ['sr' => 'Љубљана', 'mk' => 'Љубљана', 'en' => 'Ljubljana'], 'latitude' => 46.0569, 'longitude' => 14.5058, 'population' => 295000],
            ['country_code' => 'SI', 'name' => 'Maribor', 'name_localized' => ['sr' => 'Марибор', 'en' => 'Maribor'], 'latitude' => 46.5547, 'longitude' => 15.6459, 'population' => 96000],
            ['country_code' => 'SI', 'name' => 'Celje', 'name_localized' => ['sr' => 'Цеље', 'en' => 'Celje'], 'latitude' => 46.2311, 'longitude' => 15.2683, 'population' => 38000],
            ['country_code' => 'SI', 'name' => 'Kranj', 'name_localized' => ['sr' => 'Крањ', 'en' => 'Kranj'], 'latitude' => 46.2389, 'longitude' => 14.3556, 'population' => 37000],
            ['country_code' => 'SI', 'name' => 'Koper', 'name_localized' => ['sr' => 'Копер', 'en' => 'Koper'], 'latitude' => 45.5481, 'longitude' => 13.7302, 'population' => 25000],
            ['country_code' => 'SI', 'name' => 'Novo Mesto', 'name_localized' => ['sr' => 'Ново Место', 'en' => 'Novo Mesto'], 'latitude' => 45.8010, 'longitude' => 15.1710, 'population' => 23000],
            ['country_code' => 'SI', 'name' => 'Velenje', 'name_localized' => ['sr' => 'Веленје', 'en' => 'Velenje'], 'latitude' => 46.3592, 'longitude' => 15.1103, 'population' => 25000],
            ['country_code' => 'SI', 'name' => 'Nova Gorica', 'name_localized' => ['sr' => 'Нова Горица', 'en' => 'Nova Gorica'], 'latitude' => 45.9550, 'longitude' => 13.6483, 'population' => 13000],
            ['country_code' => 'SI', 'name' => 'Ptuj', 'name_localized' => ['sr' => 'Птуј', 'en' => 'Ptuj'], 'latitude' => 46.4200, 'longitude' => 15.8700, 'population' => 18000],
            ['country_code' => 'SI', 'name' => 'Domžale', 'name_localized' => ['sr' => 'Домжале', 'en' => 'Domzale'], 'latitude' => 46.1386, 'longitude' => 14.5947, 'population' => 13000],
        ];
    }
}
