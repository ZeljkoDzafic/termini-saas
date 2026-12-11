<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Marketplace\SlotDiscoveryService;
use App\Domain\Scheduling\GroupSessionFullException;
use App\Domain\Scheduling\GroupSessionService;
use App\Domain\Scheduling\PublicBookingService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\AppointmentResource;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Tenancy\RunsInTenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * ADR T-0001 korak 4: grupni termini. Sesija rezervise osoblje i resurs jednom, polaznici dijele sesiju do kapaciteta,
 * popunjena sesija odbija novog polaznika, a prazna sesija oslobadja osoblje i resurs.
 */
final class GroupSessionsTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;
    use RestrictedDatabaseRole;

    private Organization $organization;

    private Location $location;

    private ProviderEngagement $engagement;

    private Service $yoga;

    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = $this->makeOrganization();
        $this->location = $this->makeLocation($this->organization, ['public_listed' => true, 'public_slug' => 'grp-'.bin2hex(random_bytes(3))]);
        $this->location->forceFill(['booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 60])->save();
        app(TenantContext::class)->set($this->organization->id);
        $this->monday = CarbonImmutable::parse('next monday', 'Europe/Sarajevo')->addWeek()->startOfDay();
        $this->makeOpeningHours($this->location, weekday: 1, opensAt: '08:00:00', closesAt: '14:00:00');
        $this->engagement = $this->makeEngagement($this->makeProvider(), $this->organization, $this->location);
        $this->makeEngagementSchedule($this->engagement, $this->location, weekday: 1, startsAt: '08:00:00', endsAt: '14:00:00');
        $this->makeChair($this->organization, $this->location);
        $this->yoga = $this->makeService($this->organization, ['name' => 'Joga', 'duration_min' => 60, 'group_capacity' => 2, 'public' => true]);
    }

    private function at(int $h): CarbonImmutable
    {
        return $this->monday->setTime($h, 0);
    }

    public function test_attendees_share_one_session_up_to_capacity(): void
    {
        $group = app(GroupSessionService::class);
        [$p1, $p2, $p3] = [PatientIdentity::create([]), PatientIdentity::create([]), PatientIdentity::create([])];

        $s1 = $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), $p1->id);
        $s2 = $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), $p2->id);

        $this->assertSame($s1->id, $s2->id, 'isti termin-sesija');
        $this->assertSame(1, Appointment::query()->where('service_id', $this->yoga->id)->count());
        $this->assertSame(1, ProviderBusyInterval::query()->where('appointment_id', $s1->id)->count(), 'osoblje se rezervise jednom');
        $this->assertSame(1, AppointmentResource::query()->where('appointment_id', $s1->id)->count(), 'resurs se rezervise jednom');
        $this->assertSame(2, $group->taken($s1));

        // Ponovna prijava istog klijenta je idempotentna.
        $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), $p1->id);
        $this->assertSame(2, $group->taken($s1));

        $this->expectException(GroupSessionFullException::class);
        $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), $p3->id);
    }

    public function test_leaving_frees_a_spot_and_empty_session_releases_staff_and_resource(): void
    {
        $group = app(GroupSessionService::class);
        [$p1, $p2, $p3] = [PatientIdentity::create([]), PatientIdentity::create([]), PatientIdentity::create([])];
        $session = $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), $p1->id);
        $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), $p2->id);

        $this->assertTrue($group->leave($session, $p1->id));
        $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), $p3->id);
        $this->assertSame(2, $group->taken($session));

        $group->leave($session, $p2->id);
        $group->leave($session, $p3->id);
        $this->assertSame(AppointmentStatus::Cancelled, $session->fresh()?->status);
        $this->assertSame(0, ProviderBusyInterval::query()->where('appointment_id', $session->id)->where('active', true)->count());
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $session->id)->where('active', true)->count());
    }

    public function test_public_discovery_offers_existing_session_with_free_spots_and_hides_it_when_full(): void
    {
        $group = app(GroupSessionService::class);
        $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), PatientIdentity::create([])->id);
        $discovery = app(SlotDiscoveryService::class);
        $key = static fn (array $slots): array => array_map(static fn (mixed $s): string => CarbonImmutable::parse(is_array($s) && is_string($s['starts_at'] ?? null) ? $s['starts_at'] : 'now')->setTimezone('Europe/Sarajevo')->format('H:i'), $slots);
        $window = [$this->at(8), $this->at(14)];

        // Slobodnih mjesta ima: sesija u 10:00 se nudi javnosti (sa ostalim slobodnim slotovima).
        $this->assertContains('10:00', $key($discovery->publicFreeSlots($this->location, $this->yoga, ...$window)));

        $group->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), PatientIdentity::create([])->id);
        $this->assertNotContains('10:00', $key($discovery->publicFreeSlots($this->location, $this->yoga, ...$window)));
    }

    public function test_public_booking_service_routes_group_service_to_session_join(): void
    {
        $patient = PatientIdentity::create([]);
        $other = PatientIdentity::create([]);
        $start = CarbonImmutable::parse('next monday', 'Europe/Sarajevo')->addWeeks(2)->setTime(10, 0);
        $service = app(PublicBookingService::class);
        $provider = $this->engagement->provider_id;

        $a = $service->book($this->location, $this->yoga, $start, $provider, $patient);
        $b = $service->book($this->location, $this->yoga, $start, $provider, $other);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        $this->assertSame(2, AppointmentAttendee::query()->where('appointment_id', $a->id)->count());
    }

    public function test_attendees_are_tenant_scoped_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $session = app(GroupSessionService::class)->join($this->yoga, $this->location, $this->engagement, $this->at(10), $this->at(11), PatientIdentity::create([])->id);
        $this->assertSame(AppointmentStatus::Confirmed, $session->status);
        $other = $this->makeOrganization();
        app(TenantContext::class)->forget();

        $this->asRestricted();
        $this->assertSame(0, DB::table('appointment_attendees')->count(), 'bez konteksta nista');
        $this->assertSame(1, RunsInTenant::run($this->organization->id, static fn (): int => AppointmentAttendee::query()->count()));
        $this->assertSame(0, RunsInTenant::run($other->id, static fn (): int => AppointmentAttendee::query()->count()));
    }
}
