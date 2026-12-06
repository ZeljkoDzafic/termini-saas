<?php

declare(strict_types=1);

namespace Tests\Feature\Emergency;

use App\Domain\Emergency\DutyShiftService;
use App\Domain\Emergency\OverlappingDutyShiftException;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T901 / ADR-0010: CRUD + publish workflow za emergency_duty_shifts.
 */
final class DutyShiftServiceTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_draft_shift_is_not_published_by_default(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $service = new DutyShiftService;
        $shift = $service->create($location, new TimeRange(CarbonImmutable::now(), CarbonImmutable::now()->addHours(4)));

        $this->assertFalse($shift->published);
    }

    public function test_overlapping_published_shifts_on_same_location_are_rejected(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $service = new DutyShiftService;

        $start = CarbonImmutable::parse('2026-07-01 20:00:00', 'UTC');
        $end = $start->addHours(8); // preko ponoci: 20:00 -> 04:00

        $first = $service->create($location, new TimeRange($start, $end));
        $service->publish($first);

        // Preklapajuca smjena (pocinje SREDINOM prve) na ISTOJ lokaciji.
        $overlapping = $service->create($location, new TimeRange($start->addHours(2), $end->addHours(2)));

        $this->expectException(OverlappingDutyShiftException::class);
        $service->publish($overlapping);
    }

    public function test_two_draft_shifts_can_overlap_without_error(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $service = new DutyShiftService;
        $start = CarbonImmutable::parse('2026-07-01 20:00:00', 'UTC');

        // Obje ostaju draft (nikad publish()) — EXCLUDE USING gist vazi samo WHERE (published),
        // pa se draft smjene smiju preklapati bez greske (dozvoljava planiranje unaprijed).
        $first = $service->create($location, new TimeRange($start, $start->addHours(8)));
        $second = $service->create($location, new TimeRange($start->addHours(2), $start->addHours(10)));

        $this->assertFalse($first->published);
        $this->assertFalse($second->published);
    }

    /**
     * Dezurna smjena preko ponoci (22:00-02:00) mora biti "otvorena" u 01:00 sljedeceg dana —
     * dokazano preko OpenNowChecker-a nije direktno primjenjivo (to je za location_opening_hours),
     * ali IntervalSet round-trip u IntervalPropertyTest vec dokazuje storage; ovdje dokazujemo da
     * publish() prihvata takvu smjenu bez greske (schema CHECK lower(slot) < upper(slot) i dalje
     * prolazi za smjenu koja prelazi ponoc).
     */
    public function test_shift_spanning_midnight_can_be_published_without_error(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $service = new DutyShiftService;
        $start = CarbonImmutable::parse('2026-07-10 22:00:00', 'UTC');
        $end = CarbonImmutable::parse('2026-07-11 02:00:00', 'UTC');

        $shift = $service->create($location, new TimeRange($start, $end));
        $service->publish($shift);

        $freshShift = $shift->fresh();
        $this->assertNotNull($freshShift);
        $this->assertTrue($freshShift->published);
    }

    public function test_unpublish_makes_shift_draft_again(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $service = new DutyShiftService;
        $shift = $service->create($location, new TimeRange(CarbonImmutable::now(), CarbonImmutable::now()->addHours(4)));
        $service->publish($shift);
        $freshShift = $shift->fresh();
        $this->assertNotNull($freshShift);
        $this->assertTrue($freshShift->published);

        $service->unpublish($shift);
        $freshShift = $shift->fresh();
        $this->assertNotNull($freshShift);
        $this->assertFalse($freshShift->published);
    }
}
