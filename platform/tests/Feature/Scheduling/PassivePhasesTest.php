<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Availability\PhasePlan;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\RescheduleService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\AppointmentStatus;
use App\Models\Location;
use App\Models\Organization;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Models\ServicePhase;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * ADR T-0001 korak 3 (`passive_phases`): usluga sa aktivnim i pasivnim fazama. Osoblje je zauzeto samo u aktivnim fazama,
 * resurs cijelo trajanje; engine, potvrda, pomjeranje i otkaz se slazu, a nema dvostrukog bookinga (Ustav §5).
 */
final class PassivePhasesTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private Organization $organization;

    private Location $location;

    private ProviderEngagement $engagement;

    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = $this->makeOrganization();
        $this->location = $this->makeLocation($this->organization);
        app(TenantContext::class)->set($this->organization->id);
        $this->monday = CarbonImmutable::parse('next monday', 'Europe/Sarajevo')->addWeek()->startOfDay();
        $this->makeOpeningHours($this->location, weekday: 1, opensAt: '08:00:00', closesAt: '14:00:00');
        $this->engagement = $this->makeEngagement($this->makeProvider(), $this->organization, $this->location);
        $this->makeEngagementSchedule($this->engagement, $this->location, weekday: 1, startsAt: '08:00:00', endsAt: '14:00:00');
        $this->makeChair($this->organization, $this->location);
        $this->makeChair($this->organization, $this->location);
    }

    private function colouring(): Service
    {
        $service = $this->makeService($this->organization, ['name' => 'Farbanje', 'duration_min' => 70]);

        foreach ([['active', 20], ['passive', 30], ['active', 20]] as $i => [$kind, $minutes]) {
            ServicePhase::create(['organization_id' => $this->organization->id, 'service_id' => $service->id, 'position' => $i, 'kind' => $kind, 'duration_min' => $minutes]);
        }

        return $service;
    }

    private function at(int $h, int $m = 0): CarbonImmutable
    {
        return $this->monday->setTime($h, $m);
    }

    public function test_plan_splits_active_segments_and_requires_active_edges(): void
    {
        $plan = PhasePlan::fromPhases([['active' => true, 'minutes' => 20], ['active' => false, 'minutes' => 30], ['active' => true, 'minutes' => 20], ['active' => true, 'minutes' => 10]]);

        $this->assertSame(80, $plan->totalMinutes());
        $this->assertSame([[0, 20], [50, 30]], $plan->activeSegments());

        $windows = $plan->providerWindows($this->at(10), 5, 10);
        $this->assertCount(2, $windows);
        $this->assertSame('09:55', $windows[0]->start?->setTimezone('Europe/Sarajevo')->format('H:i'));
        $this->assertSame('10:20', $windows[0]->end?->setTimezone('Europe/Sarajevo')->format('H:i'));
        $this->assertSame('10:50', $windows[1]->start?->setTimezone('Europe/Sarajevo')->format('H:i'));
        $this->assertSame('11:30', $windows[1]->end?->setTimezone('Europe/Sarajevo')->format('H:i'));

        $this->expectException(InvalidArgumentException::class);
        PhasePlan::fromPhases([['active' => false, 'minutes' => 10], ['active' => true, 'minutes' => 10]]);
    }

    public function test_booking_busies_staff_only_in_active_phases_and_frees_passive_window_for_other_work(): void
    {
        $colouring = $this->colouring();
        $quick = $this->makeService($this->organization, ['name' => 'Brzo', 'duration_min' => 20]);
        $booking = app(BookingService::class);

        $a = $booking->confirm($colouring, $this->location, $this->engagement, $this->at(10), $this->at(11, 10), null);

        $busy = ProviderBusyInterval::query()->where('appointment_id', $a->id)->where('active', true)->orderBy('slot')->get();
        $this->assertCount(2, $busy, 'po jedan interval za svaku aktivnu fazu');

        // Pasivni prozor 10:20-10:50: engine nudi drugu uslugu istom osoblju (druga stolica), ali ne u aktivnoj fazi.
        $starts = array_map(static fn ($s): string => $s->start->setTimezone('Europe/Sarajevo')->format('H:i'), app(AvailabilityEngine::class)->findSlots($quick, $this->location, $this->at(10), $this->at(11, 30)));
        $this->assertContains('10:20', $starts);
        $this->assertNotContains('10:00', $starts);

        $b = $booking->confirm($quick, $this->location, $this->engagement, $this->at(10, 20), $this->at(10, 40), null);
        $this->assertSame(AppointmentStatus::Confirmed, $b->status);

        try {
            $booking->confirm($quick, $this->location, $this->engagement, $this->at(10, 10), $this->at(10, 30), null);
            $this->fail('aktivna faza mora blokirati osoblje');
        } catch (SlotNoLongerAvailableException) {
            $this->addToAssertionCount(1);
        }

        app(CancellationService::class)->cancel($a);
        $this->assertSame(0, ProviderBusyInterval::query()->where('appointment_id', $a->id)->where('active', true)->count());
    }

    public function test_engine_offers_phased_slots_matching_brute_force(): void
    {
        $colouring = $this->colouring();
        $quick = $this->makeService($this->organization, ['name' => 'Brzo', 'duration_min' => 30]);
        app(BookingService::class)->confirm($quick, $this->location, $this->engagement, $this->at(9), $this->at(9, 30), null);
        app(BookingService::class)->confirm($quick, $this->location, $this->engagement, $this->at(11), $this->at(11, 30), null);

        $offered = array_map(static fn ($s): int => (int) $s->start->diffInMinutes($s->start->startOfDay()->setTimezone('Europe/Sarajevo')->setTime(8, 0), false), app(AvailabilityEngine::class)->findSlots($colouring, $this->location, $this->at(8), $this->at(14)));

        // Brute force po minutama: pocetak s je valjan ako [s, s+20) i [s+50, s+70) ne diraju zauzece osoblja, a ceo prozor staje u radno vrijeme.
        $busy = [[9 * 60, 9 * 60 + 30], [11 * 60, 11 * 60 + 30]];
        $valid = [];
        for ($s = 8 * 60; $s + 70 <= 14 * 60; $s++) {
            $ok = true;
            foreach ([[$s, $s + 20], [$s + 50, $s + 70]] as [$f, $t]) {
                foreach ($busy as [$bf, $bt]) {
                    $ok = $ok && ($t <= $bf || $f >= $bt);
                }
            }
            if ($ok) {
                $valid[$s] = true;
            }
        }

        $offeredMinutes = array_map(static fn (int $diff): int => 8 * 60 - $diff, $offered);
        $this->assertNotEmpty($offeredMinutes);

        foreach ($offeredMinutes as $s) {
            $this->assertArrayHasKey($s, $valid, "ponudjen nevaljan pocetak {$s}");
        }

        // 08:00 nije valjan (druga aktivna faza 08:50-09:10 dira zauzece 09:00-09:30), 08:40 je prvi valjan pocetak.
        $this->assertNotContains(8 * 60, $offeredMinutes);
        $this->assertContains(8 * 60 + 40, $offeredMinutes);
        $this->assertSame(8 * 60 + 40, min($offeredMinutes));
    }

    public function test_reschedule_rewrites_segments(): void
    {
        $colouring = $this->colouring();
        $booking = app(BookingService::class);
        $a = $booking->confirm($colouring, $this->location, $this->engagement, $this->at(9), $this->at(10, 10), null);

        app(RescheduleService::class)->reschedule($a, $this->at(11));

        $active = ProviderBusyInterval::query()->where('appointment_id', $a->id)->where('active', true)->get();
        $this->assertCount(2, $active);
        $slot = $active->map(static fn (ProviderBusyInterval $i): TimeRange => $i->slot)->sortBy(static fn (TimeRange $t) => $t->start)->first();
        $this->assertSame('11:00', $slot?->start?->setTimezone('Europe/Sarajevo')->format('H:i'));
    }
}
