<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\HoldService;
use App\Domain\Scheduling\RescheduleService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\Location;
use App\Models\Organization;
use App\Models\ProviderEngagement;
use App\Models\Resource;
use App\Models\ResourceBlock;
use App\Models\Service;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * ADR T-0001 korak 2: usluga koja zauzima `resource_quantity` RAZLICITIH primarnih resursa odjednom (npr. masaza za dvoje u
 * dvije sobe). Dostupnost (engine), potvrda, drzanje (hold) i pomjeranje moraju se slagati: slot se nudi samo kad su
 * slobodna svi potrebni resursi, a potvrda je sve-ili-nista.
 */
final class MultiResourceBookingTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private Organization $organization;

    private Location $location;

    private ProviderEngagement $engagement;

    /** @var list<resource> */
    private array $chairs = [];

    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = $this->makeOrganization();
        $this->location = $this->makeLocation($this->organization);
        app(TenantContext::class)->set($this->organization->id);

        // Buduci ponedjeljak: pomjeranje termina odbija proslost.
        $this->monday = CarbonImmutable::parse('next monday', 'Europe/Sarajevo')->addWeek()->startOfDay();
        $this->makeOpeningHours($this->location, weekday: 1, opensAt: '08:00:00', closesAt: '12:00:00');
        $provider = $this->makeProvider();
        $this->engagement = $this->makeEngagement($provider, $this->organization, $this->location);
        $this->makeEngagementSchedule($this->engagement, $this->location, weekday: 1, startsAt: '08:00:00', endsAt: '12:00:00');
        $this->chairs = [$this->makeChair($this->organization, $this->location), $this->makeChair($this->organization, $this->location)];
    }

    public function test_slot_is_offered_only_while_enough_distinct_resources_are_free(): void
    {
        $pair = $this->makeService($this->organization, ['resource_quantity' => 2, 'duration_min' => 60]);
        $single = $this->makeService($this->organization, ['name' => 'Pojedinacna', 'duration_min' => 60]);

        // Druga stolica je blokirana 09:00-10:00: za dvoje nema slota koji dodiruje taj sat, za jednu osobu ima.
        ResourceBlock::create([
            'organization_id' => $this->organization->id,
            'resource_id' => $this->chairs[1]->id,
            'slot' => new TimeRange($this->monday->setTime(9, 0), $this->monday->setTime(10, 0)),
        ]);

        $startsOf = fn (Service $service): array => array_map(
            static fn ($slot): string => $slot->start->setTimezone('Europe/Sarajevo')->format('H:i'),
            app(AvailabilityEngine::class)->findSlots($service, $this->location, $this->monday->setTime(8, 0), $this->monday->setTime(12, 0)),
        );

        $this->assertContains('09:00', $startsOf($single));
        $this->assertNotContains('09:00', $startsOf($pair));
        $this->assertContains('10:00', $startsOf($pair));
        $this->assertContains('08:00', $startsOf($pair));
    }

    public function test_service_needing_more_resources_than_exist_is_never_offered(): void
    {
        $three = $this->makeService($this->organization, ['resource_quantity' => 3, 'duration_min' => 60]);

        $this->assertSame([], app(AvailabilityEngine::class)->findSlots($three, $this->location, $this->monday->setTime(8, 0), $this->monday->setTime(12, 0)));
    }

    public function test_confirm_reserves_distinct_resources_atomically_and_blocks_the_slot_for_others(): void
    {
        $pair = $this->makeService($this->organization, ['resource_quantity' => 2, 'duration_min' => 60]);
        $single = $this->makeService($this->organization, ['name' => 'Pojedinacna', 'duration_min' => 60]);
        $start = $this->monday->setTime(10, 0);

        $appointment = app(BookingService::class)->confirm($pair, $this->location, $this->engagement, $start, $start->addHour(), null);

        $reserved = AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->pluck('resource_id')->all();
        $this->assertCount(2, $reserved);
        $this->assertEqualsCanonicalizing([$this->chairs[0]->id, $this->chairs[1]->id], $reserved);

        // Oba resursa su zauzeta: ni usluga za jednu osobu ne moze u isti termin (drugi provider bi bio potreban, a resursa nema).
        $provider2 = $this->makeProvider();
        $engagement2 = $this->makeEngagement($provider2, $this->organization, $this->location);
        $this->makeEngagementSchedule($engagement2, $this->location, weekday: 1, startsAt: '08:00:00', endsAt: '12:00:00');
        $this->expectException(SlotNoLongerAvailableException::class);
        app(BookingService::class)->confirm($single, $this->location, $engagement2, $start, $start->addHour(), null);
    }

    public function test_one_busy_resource_makes_the_pair_unavailable_and_nothing_is_left_behind(): void
    {
        $pair = $this->makeService($this->organization, ['resource_quantity' => 2, 'duration_min' => 60]);
        $single = $this->makeService($this->organization, ['name' => 'Pojedinacna', 'duration_min' => 60]);
        $start = $this->monday->setTime(10, 0);

        // Jedan klijent uzima jednu stolicu.
        app(BookingService::class)->confirm($single, $this->location, $this->engagement, $start, $start->addHour(), null);

        $provider2 = $this->makeProvider();
        $engagement2 = $this->makeEngagement($provider2, $this->organization, $this->location);
        $this->makeEngagementSchedule($engagement2, $this->location, weekday: 1, startsAt: '08:00:00', endsAt: '12:00:00');
        $before = AppointmentResource::query()->count();

        try {
            app(BookingService::class)->confirm($pair, $this->location, $engagement2, $start, $start->addHour(), null);
            $this->fail('Za dvoje je slobodna samo jedna stolica.');
        } catch (SlotNoLongerAvailableException) {
            $this->assertSame($before, AppointmentResource::query()->count(), 'Nema djelimicne rezervacije.');
            $this->assertSame(1, Appointment::query()->count());
        }

        // Engine to potvrdjuje: za dvoje u 10:00 nema ponude.
        $offered = array_map(
            static fn ($slot): string => $slot->start->setTimezone('Europe/Sarajevo')->format('H:i'),
            app(AvailabilityEngine::class)->findSlots($pair, $this->location, $this->monday->setTime(8, 0), $this->monday->setTime(12, 0)),
        );
        $this->assertNotContains('10:00', $offered);
    }

    public function test_hold_and_reschedule_use_the_same_quantity(): void
    {
        $pair = $this->makeService($this->organization, ['resource_quantity' => 2, 'duration_min' => 60]);
        $start = $this->monday->setTime(9, 0);

        $hold = app(HoldService::class)->hold($pair, $this->location, $this->engagement, $start, $start->addHour(), null);
        $this->assertSame(2, AppointmentResource::query()->where('appointment_id', $hold->id)->where('active', true)->count());

        // Pomjeranje potvrdjenog termina za dvoje u sat u kojem je jedna stolica blokirana mora pasti.
        $confirmed = app(BookingService::class)->confirm($pair, $this->location, $this->engagement, $this->monday->setTime(11, 0), $this->monday->setTime(12, 0), null);
        ResourceBlock::create([
            'organization_id' => $this->organization->id,
            'resource_id' => $this->chairs[0]->id,
            'slot' => new TimeRange($this->monday->setTime(10, 0), $this->monday->setTime(11, 0)),
        ]);

        $this->expectException(SlotNoLongerAvailableException::class);
        app(RescheduleService::class)->reschedule($confirmed, $this->monday->setTime(10, 0));
    }
}
