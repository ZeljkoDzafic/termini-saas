<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PublicHoliday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * T1007 — državni i entitetski praznici BiH kao PODATAK u `public_holidays`, nikad hardkodovana
 * lista u kodu (acceptance; App\Domain\Availability\PublicHolidayResolver čita isključivo bazu).
 * Entiteti se predstavljaju ISO 3166-2 `subdivision_code`-om (BA-BIH, BA-SRP, BA-BRC — komentar
 * uz tabelu u db/schema.sql sekcija 08); `NULL` znači praznik na nivou cijele države.
 *
 * VAŽNA NAPOMENA (isti obrazac kao config/triage.php): ovo je POČETNI, PRAVNO NEPROVJEREN skup
 * datuma i lista MORA proći ljudsku (pravnu) provjeru prije puštanja u produkciju. Pravno
 * važenje praznika u BiH je entitetski specifično i dijelom sporno:
 *  - BiH NEMA državni zakon o praznicima — Nova godina (1-2.1.) i Praznik rada (1-2.5.) su ovdje
 *    modelovani kao državni (`subdivision_code` NULL) pragmatično, jer ih propisi OBA entiteta i
 *    Brčko distrikta jednako priznaju;
 *  - Dan nezavisnosti (1.3.) i Dan državnosti (25.11.) se obilježavaju SAMO u FBiH (BA-BIH), u
 *    RS nisu neradni — zato su entitetski, ne državni;
 *  - Dan Republike (9.1., BA-SRP) je Ustavni sud BiH proglasio neustavnim, ali se u RS i dalje
 *    obilježava kao neradni dan — unos je OPERATIVNI podatak o neradnom danu ordinacija, ne
 *    pravni stav platforme; OBAVEZNA ljudska provjera prije produkcije;
 *  - vjerski praznici (Bajrami, Božići, Uskrsi...) su namjerno IZOSTAVLJENI jer su pokretni ili
 *    konfesionalno vezani za radni status pojedinca, ne lokacije — dodaju se ručno kroz admin
 *    unos kad pravna provjera definiše pravila.
 */
final class PublicHolidaySeeder extends Seeder
{
    /** ISO 3166-2:BA — Federacija Bosne i Hercegovine. */
    public const string SUBDIVISION_FBIH = 'BA-BIH';

    /** ISO 3166-2:BA — Republika Srpska. */
    public const string SUBDIVISION_RS = 'BA-SRP';

    /** ISO 3166-2:BA — Brčko distrikt. */
    public const string SUBDIVISION_BRCKO = 'BA-BRC';

    public function run(): void
    {
        // Fiksni datumi (mjesec-dan) se seedaju za tekuću i narednu godinu — `holiday_date` je
        // konkretan datum, ne ponavljajuće pravilo, pa punjenje za naredne godine mora biti
        // operativni (godišnji) posao dok se ne uvede automatika.
        $currentYear = CarbonImmutable::now()->year;

        foreach ([$currentYear, $currentYear + 1] as $year) {
            foreach ($this->bosniaHolidays() as $holiday) {
                // UNIQUE NULLS NOT DISTINCT (country_code, subdivision_code, holiday_date) —
                // updateOrCreate čini seeder idempotentnim (ponovno pokretanje ne duplira redove).
                PublicHoliday::query()->updateOrCreate(
                    [
                        'country_code' => 'BA',
                        'subdivision_code' => $holiday['subdivision_code'],
                        'holiday_date' => sprintf('%04d-%s', $year, $holiday['month_day']),
                    ],
                    ['name' => $holiday['name']],
                );
            }
        }
    }

    /**
     * @return list<array{month_day: string, subdivision_code: string|null, name: array<string, string>}>
     */
    private function bosniaHolidays(): array
    {
        return [
            // — Državni nivo (subdivision_code NULL): priznati u oba entiteta i Brčko distriktu —
            ['month_day' => '01-01', 'subdivision_code' => null, 'name' => ['bs' => 'Nova godina', 'en' => 'New Year\'s Day']],
            ['month_day' => '01-02', 'subdivision_code' => null, 'name' => ['bs' => 'Nova godina (drugi dan)', 'en' => 'New Year\'s Day (second day)']],
            ['month_day' => '05-01', 'subdivision_code' => null, 'name' => ['bs' => 'Praznik rada', 'en' => 'Labour Day']],
            ['month_day' => '05-02', 'subdivision_code' => null, 'name' => ['bs' => 'Praznik rada (drugi dan)', 'en' => 'Labour Day (second day)']],

            // — Federacija BiH (BA-BIH): u RS se ne obilježavaju kao neradni —
            ['month_day' => '03-01', 'subdivision_code' => self::SUBDIVISION_FBIH, 'name' => ['bs' => 'Dan nezavisnosti Bosne i Hercegovine', 'en' => 'Independence Day of Bosnia and Herzegovina']],
            ['month_day' => '11-25', 'subdivision_code' => self::SUBDIVISION_FBIH, 'name' => ['bs' => 'Dan državnosti Bosne i Hercegovine', 'en' => 'Statehood Day of Bosnia and Herzegovina']],

            // — Republika Srpska (BA-SRP): vidi napomenu o 9.1. u docblocku klase —
            ['month_day' => '01-09', 'subdivision_code' => self::SUBDIVISION_RS, 'name' => ['bs' => 'Dan Republike Srpske', 'en' => 'Day of Republika Srpska']],
            ['month_day' => '11-21', 'subdivision_code' => self::SUBDIVISION_RS, 'name' => ['bs' => 'Dan uspostavljanja Opšteg okvirnog sporazuma za mir (Dejtonski sporazum)', 'en' => 'Day of the Establishment of the General Framework Agreement for Peace (Dayton Agreement)']],

            // — Brčko distrikt (BA-BRC) —
            ['month_day' => '03-08', 'subdivision_code' => self::SUBDIVISION_BRCKO, 'name' => ['bs' => 'Dan uspostavljanja Brčko distrikta', 'en' => 'Day of the Establishment of the Brčko District']],
        ];
    }
}
