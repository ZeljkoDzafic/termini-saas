<?php

declare(strict_types=1);

namespace Tests\Feature\Availability;

use App\Domain\Availability\AvailabilityEngine;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * ARCHITECTURE.md "Dostupnost kao presjek intervala" / Ustav §5: "Timezone se nosi na lokaciji,
 * ne na serveru i ne na klijentu." Ovaj test namjerno postavlja SERVERSKI timezone na
 * America/New_York (potpuno drugu zonu od lokacije, Europe/Sarajevo) da dokaze da AvailabilityEngine
 * racuna u timezone-u LOKACIJE, ne u serverskom — isti obrazac kao
 * tests/Feature/Directory/OpenNowTimezoneTest.
 */
final class TimezoneTest extends TestCase
{
    use BookingFixtures;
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

    public function test_slots_are_computed_in_location_timezone_not_server_timezone(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, ['timezone' => 'Europe/Sarajevo']);
        app(TenantContext::class)->set($organization->id);

        // Fiksni trenutak u januaru (CET/EST bez DST dvosmislenosti):
        // 07:00 UTC = 08:00 Europe/Sarajevo (UTC+1) = 02:00 America/New_York (UTC-5).
        $mondayUtc = CarbonImmutable::parse('2026-01-05T00:00:00Z'); // ponedjeljak 00:00 UTC
        $localSarajevo = $mondayUtc->setTimezone('Europe/Sarajevo');
        $this->assertSame(1, $localSarajevo->dayOfWeek, 'Test pretpostavka: 2026-01-05 mora biti ponedjeljak po Sarajevu.');

        // Radno vrijeme 08:00-16:00 PO SARAJEVU. Da je serverski (New York) timezone slucajno
        // koristen, isti civilni sat 08:00-16:00 bi predstavljao sasvim drugi apsolutni prozor
        // (5h kasnije u UTC), i test bi to otkrio jer trazimo slotove u UTC prozoru izracunatom
        // iz Sarajevo lokalnog vremena.
        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '16:00:00');

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '16:00:00');
        $this->makeChair($organization, $location);
        $service = $this->makeService($organization, ['duration_min' => 60]);

        $engine = app(AvailabilityEngine::class);

        $rangeStart = $mondayUtc; // 00:00 UTC ponedjeljka
        $rangeEnd = $mondayUtc->addDay();

        $slots = $engine->findSlots($service, $location, $rangeStart, $rangeEnd);

        $this->assertNotEmpty($slots, 'Radno vrijeme 08-16 po Sarajevu mora proizvesti slotove kad se pretraga radi preko citavog UTC dana.');

        $expectedFirstSlotStartUtc = CarbonImmutable::parse('2026-01-05T08:00:00', 'Europe/Sarajevo')->setTimezone('UTC');

        $this->assertTrue(
            $slots[0]->start->equalTo($expectedFirstSlotStartUtc),
            sprintf(
                'Prvi slot mora poceti u 07:00 UTC (08:00 po Sarajevu), ne u nekom vremenu izracunatom preko serverskog America/New_York. Dobijeno: %s',
                $slots[0]->start->toIso8601String(),
            ),
        );

        // 08:00 po Sarajevu je 02:00 po New Yorku — da je serverski tz slucajno upotrijebljen kao
        // "lokacijski", prvi slot bi pocinjao u sasvim drugom UTC trenutku (07:00 + 5h = 12:00 UTC).
        $wrongIfServerTimezoneWereUsed = CarbonImmutable::parse('2026-01-05T08:00:00', 'America/New_York')->setTimezone('UTC');
        $this->assertFalse($slots[0]->start->equalTo($wrongIfServerTimezoneWereUsed));
    }
}
