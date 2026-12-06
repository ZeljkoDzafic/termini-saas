<?php

declare(strict_types=1);

namespace Tests\Feature\Directory;

use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Support\Database\Values\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DIRECTORY-GEO.md "Otvoreno sada" / docs/TESTING.md "Geo korektnost": izracun MORA biti u
 * timezone-u LOKACIJE, nikad servera. Test namjerno postavlja SERVERSKI timezone na
 * America/New_York (potpuno drugu zonu od lokacije, Europe/Sarajevo) da dokaze da rezultat ne
 * zavisi od serverskog podrazumijevanog timezone-a.
 */
final class OpenNowTimezoneTest extends TestCase
{
    use DatabaseTransactions;

    private string $originalDefaultTimezone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefaultTimezone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');
        config(['app.timezone' => 'America/New_York']);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalDefaultTimezone);
        config(['app.timezone' => 'UTC']);

        parent::tearDown();
    }

    public function test_open_now_uses_location_timezone_not_server_timezone(): void
    {
        // Fiksni trenutak (januar — CET/EST bez DST dvosmislenosti):
        // 09:00 UTC = 10:00 Europe/Sarajevo (UTC+1) = 04:00 America/New_York (UTC-5).
        $fixedUtc = CarbonImmutable::parse('2026-01-15T09:00:00Z');
        $localSarajevo = $fixedUtc->setTimezone('Europe/Sarajevo');

        $this->assertSame('10:00', $localSarajevo->format('H:i'), 'Test pretpostavka o UTC+1 nije tacna — provjeri fiksni datum.');
        $this->assertSame('04:00', $fixedUtc->setTimezone('America/New_York')->format('H:i'), 'Test pretpostavka o serverskom (NY) vremenu nije tacna.');

        $organization = Organization::create([
            'legal_name' => 'Ordinacija Sarajevo d.o.o.',
            'public_name' => 'Ordinacija Sarajevo',
            'country_code' => 'BA',
        ]);

        $location = Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija Sarajevo',
            'city' => 'Sarajevo',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => true,
        ]);

        LocationOpeningHour::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'weekday' => $localSarajevo->dayOfWeek,
            // 10:00 lokalno u Sarajevu je unutar 08-18 — "otvoreno". U New Yorku je u tom
            // trenutku 04:00, sto NIJE unutar 08-18 — da je serverski timezone slucajno
            // koristen kao fallback, test bi pukao (isOpenNow bi vratio false).
            'opens_at' => '08:00:00',
            'closes_at' => '18:00:00',
            // effective_range se postavlja EKSPLICITNO neograniceno. DB default je
            // daterange(current_date, NULL), a ovaj test koristi fiksni trenutak u januaru 2026
            // koji je u proslosti — sa defaultom radno vrijeme "jos nije na snazi", pa bi
            // isOpenNow vratio false bez obzira na timezone logiku. Test bi tada mjerio
            // effective_range, a ne ono sto tvrdi da mjeri.
            'effective_range' => new DateRange(null, null),
        ]);

        $resolver = new LocationOpeningHoursOpenNowResolver;

        $this->assertTrue(
            $resolver->isOpenNow($location, $fixedUtc),
            'isOpenNow mora racunati u timezone-u LOKACIJE (Europe/Sarajevo), ne serverskom (America/New_York).',
        );
    }

    public function test_open_now_correctly_reports_closed_outside_location_local_hours(): void
    {
        // 22:00 UTC = 23:00 Europe/Sarajevo (van radnog vremena 08-18), dok je istovremeno
        // 17:00 u New Yorku (STO BI bilo unutar 08-18 da je servreski tz pogresno koristen).
        $fixedUtc = CarbonImmutable::parse('2026-01-15T22:00:00Z');
        $localSarajevo = $fixedUtc->setTimezone('Europe/Sarajevo');

        $this->assertSame('23:00', $localSarajevo->format('H:i'));
        $this->assertSame('17:00', $fixedUtc->setTimezone('America/New_York')->format('H:i'));

        $organization = Organization::create([
            'legal_name' => 'Ordinacija Sarajevo 2 d.o.o.',
            'public_name' => 'Ordinacija Sarajevo 2',
            'country_code' => 'BA',
        ]);

        $location = Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija Sarajevo 2',
            'city' => 'Sarajevo',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => true,
        ]);

        LocationOpeningHour::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'weekday' => $localSarajevo->dayOfWeek,
            'opens_at' => '08:00:00',
            'closes_at' => '18:00:00',
            // effective_range se postavlja EKSPLICITNO neograniceno. DB default je
            // daterange(current_date, NULL), a ovaj test koristi fiksni trenutak u januaru 2026
            // koji je u proslosti — sa defaultom radno vrijeme "jos nije na snazi", pa bi
            // isOpenNow vratio false bez obzira na timezone logiku. Test bi tada mjerio
            // effective_range, a ne ono sto tvrdi da mjeri.
            'effective_range' => new DateRange(null, null),
        ]);

        $resolver = new LocationOpeningHoursOpenNowResolver;

        $this->assertFalse(
            $resolver->isOpenNow($location, $fixedUtc),
            'U 23:00 po Sarajevu ordinacija sa radnim vremenom 08-18 mora biti zatvorena, bez obzira sto je u New Yorku 17:00 (unutar 08-18).',
        );
    }
}
