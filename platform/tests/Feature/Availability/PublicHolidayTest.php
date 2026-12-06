<?php

declare(strict_types=1);

namespace Tests\Feature\Availability;

use App\Domain\Availability\PublicHolidayResolver;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PublicHoliday;
use Carbon\CarbonImmutable;
use Database\Seeders\PublicHolidaySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * T1007 — `public_holidays` po državi i entitetu BiH (spec.md US-12, AVAILABILITY-CLOSURES.md).
 *
 * Acceptance koji ovaj test dokazuje:
 *  1. seeder ubacuje i državne (`subdivision_code` NULL) i entitetske (BA-BIH/BA-SRP/BA-BRC)
 *     redove, idempotentno;
 *  2. PublicHolidayResolver vraća praznik za odgovarajući entitet i NE vraća tuđi entitetski
 *     praznik;
 *  3. praznici dolaze iz baze, ne iz hardkodovane liste — brisanje/dodavanje reda u bazi
 *     mijenja odgovor resolvera.
 */
final class PublicHolidayTest extends TestCase
{
    use DatabaseTransactions;

    private PublicHolidayResolver $resolver;

    private int $year;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PublicHolidaySeeder::class);
        $this->resolver = new PublicHolidayResolver;
        // Seeder puni tekuću i narednu godinu — testovi koriste tekuću.
        $this->year = CarbonImmutable::now()->year;
    }

    public function test_seeder_inserts_state_level_and_entity_level_rows(): void
    {
        // Državni nivo: subdivision_code NULL znači praznik na nivou cijele države.
        $this->assertTrue(
            PublicHoliday::query()
                ->where('country_code', 'BA')
                ->whereNull('subdivision_code')
                ->where('holiday_date', sprintf('%d-01-01', $this->year))
                ->exists(),
            'Nova godina (1.1.) mora postojati kao državni red (subdivision_code NULL).',
        );

        // Entitetski nivo: po jedan reprezentativan red za svaki entitet/distrikt.
        foreach ([
            PublicHolidaySeeder::SUBDIVISION_RS => sprintf('%d-01-09', $this->year),
            PublicHolidaySeeder::SUBDIVISION_FBIH => sprintf('%d-03-01', $this->year),
            PublicHolidaySeeder::SUBDIVISION_BRCKO => sprintf('%d-03-08', $this->year),
        ] as $subdivision => $date) {
            $this->assertTrue(
                PublicHoliday::query()
                    ->where('country_code', 'BA')
                    ->where('subdivision_code', $subdivision)
                    ->where('holiday_date', $date)
                    ->exists(),
                "Entitetski praznik {$date} ({$subdivision}) mora postojati.",
            );
        }
    }

    public function test_seeder_is_idempotent(): void
    {
        $countAfterFirstRun = PublicHoliday::query()->where('country_code', 'BA')->count();

        // Ponovno pokretanje ne smije duplirati redove (UNIQUE NULLS NOT DISTINCT +
        // updateOrCreate u seederu).
        $this->seed(PublicHolidaySeeder::class);

        $this->assertSame(
            $countAfterFirstRun,
            PublicHoliday::query()->where('country_code', 'BA')->count(),
            'Drugo pokretanje seedera ne smije promijeniti broj redova.',
        );
    }

    public function test_resolver_returns_entity_holiday_only_for_matching_subdivision(): void
    {
        $location = $this->makeLocation();

        // 9.1. je praznik SAMO u RS (BA-SRP) — FBiH lokacija i lokacija bez poznatog entiteta
        // ga ne smiju dobiti.
        $rsDay = $this->noon(1, 9);
        $this->assertTrue($this->resolver->isHoliday($location, $rsDay, PublicHolidaySeeder::SUBDIVISION_RS));
        $this->assertFalse($this->resolver->isHoliday($location, $rsDay, PublicHolidaySeeder::SUBDIVISION_FBIH));
        $this->assertFalse($this->resolver->isHoliday($location, $rsDay));

        // 1.3. je praznik SAMO u FBiH (BA-BIH).
        $fbihDay = $this->noon(3, 1);
        $this->assertTrue($this->resolver->isHoliday($location, $fbihDay, PublicHolidaySeeder::SUBDIVISION_FBIH));
        $this->assertFalse($this->resolver->isHoliday($location, $fbihDay, PublicHolidaySeeder::SUBDIVISION_RS));
        $this->assertFalse($this->resolver->isHoliday($location, $fbihDay));
    }

    public function test_resolver_returns_state_holiday_for_every_subdivision_and_without_one(): void
    {
        $location = $this->makeLocation();
        $newYear = $this->noon(1, 1);

        // Državni praznik (subdivision NULL) važi za sve: bez entiteta i uz bilo koji entitet.
        $this->assertTrue($this->resolver->isHoliday($location, $newYear));
        $this->assertTrue($this->resolver->isHoliday($location, $newYear, PublicHolidaySeeder::SUBDIVISION_RS));
        $this->assertTrue($this->resolver->isHoliday($location, $newYear, PublicHolidaySeeder::SUBDIVISION_FBIH));
        $this->assertTrue($this->resolver->isHoliday($location, $newYear, PublicHolidaySeeder::SUBDIVISION_BRCKO));
    }

    public function test_interval_set_contains_entity_holiday_only_for_matching_subdivision(): void
    {
        $location = $this->makeLocation();

        // Prozor koji pokriva 9.1. (Dan Republike, BA-SRP).
        $rangeStart = CarbonImmutable::parse(sprintf('%d-01-08 00:00:00', $this->year), 'Europe/Sarajevo');
        $rangeEnd = $rangeStart->addDays(3);
        $instant = $this->noon(1, 9);

        $rsSet = $this->resolver->intervalSet($location, $rangeStart, $rangeEnd, PublicHolidaySeeder::SUBDIVISION_RS);
        $this->assertTrue($rsSet->containsInstant($instant), '9.1. mora biti u IntervalSet-u za BA-SRP.');

        $fbihSet = $this->resolver->intervalSet($location, $rangeStart, $rangeEnd, PublicHolidaySeeder::SUBDIVISION_FBIH);
        $this->assertFalse($fbihSet->containsInstant($instant), '9.1. NE smije biti u IntervalSet-u za BA-BIH.');

        $stateSet = $this->resolver->intervalSet($location, $rangeStart, $rangeEnd);
        $this->assertTrue($stateSet->isEmpty(), 'Bez entiteta u prozoru 8-11.1. nema državnog praznika.');
    }

    public function test_holidays_come_from_database_not_hardcoded_list(): void
    {
        $location = $this->makeLocation();

        // Brisanje reda iz baze MORA promijeniti odgovor resolvera — da je lista hardkodovana,
        // odgovor bi ostao true (T1007 acceptance: praznik je administrativni podatak).
        $rsDay = $this->noon(1, 9);
        $this->assertTrue($this->resolver->isHoliday($location, $rsDay, PublicHolidaySeeder::SUBDIVISION_RS));

        PublicHoliday::query()
            ->where('country_code', 'BA')
            ->where('subdivision_code', PublicHolidaySeeder::SUBDIVISION_RS)
            ->where('holiday_date', sprintf('%d-01-09', $this->year))
            ->delete();

        $this->assertFalse(
            $this->resolver->isHoliday($location, $rsDay, PublicHolidaySeeder::SUBDIVISION_RS),
            'Nakon brisanja reda resolver ne smije više prijavljivati 9.1. kao praznik.',
        );

        // I obrnuto: administrativno dodat red (datum koji seeder uopšte ne poznaje) se odmah
        // poštuje bez ikakve izmjene koda.
        PublicHoliday::create([
            'country_code' => 'BA',
            'subdivision_code' => null,
            'holiday_date' => sprintf('%d-08-15', $this->year),
            'name' => ['bs' => 'Testni administrativni praznik'],
        ]);

        $this->assertTrue($this->resolver->isHoliday($location, $this->noon(8, 15)));
    }

    private function makeLocation(): Location
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija '.Str::random(8).' d.o.o.',
            'public_name' => 'Ordinacija '.Str::random(8),
            'country_code' => 'BA',
        ]);

        return Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija za praznike',
            'city' => 'Banja Luka',
            'timezone' => 'Europe/Sarajevo',
            'country_code' => 'BA',
            'public_listed' => true,
        ]);
    }

    /** Podne datog dana tekuće godine u timezone-u lokacije (Europe/Sarajevo). */
    private function noon(int $month, int $day): CarbonImmutable
    {
        // parse() baca izuzetak na nevalidan ulaz (za razliku od create() koji vraća null/false
        // zavisno od verzije Carbona) — test bi tada pao sa jasnom porukom.
        return CarbonImmutable::parse(
            sprintf('%d-%02d-%02d 12:00:00', $this->year, $month, $day),
            'Europe/Sarajevo',
        );
    }
}
