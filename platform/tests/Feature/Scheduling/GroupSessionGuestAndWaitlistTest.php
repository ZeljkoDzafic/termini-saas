<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\GroupSessionService;
use App\Domain\Scheduling\PublicBookingService;
use App\Domain\Scheduling\WaitlistOfferService;
use App\Enums\AppointmentStatus;
use App\Enums\WaitlistStatus;
use App\Models\AppointmentAttendee;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Models\WaitlistEntry;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Grupni termini: gost bez naloga se prijavljuje kao polaznik, lista cekanja po polazniku (ponuda pri oslobadjanju mjesta, prihvatanje = novi polaznik).
 */
final class GroupSessionGuestAndWaitlistTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private Organization $organization;

    private Location $location;

    private ProviderEngagement $engagement;

    private Service $yoga;

    private CarbonImmutable $start;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = $this->makeOrganization();
        $this->location = $this->makeLocation($this->organization, ['public_listed' => true, 'public_slug' => 'grp-'.bin2hex(random_bytes(3))]);
        $this->location->forceFill(['booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 60])->save();
        app(TenantContext::class)->set($this->organization->id);
        $this->makeOpeningHours($this->location, weekday: 1, opensAt: '08:00:00', closesAt: '14:00:00');
        $this->engagement = $this->makeEngagement($this->makeProvider(), $this->organization, $this->location);
        $this->makeEngagementSchedule($this->engagement, $this->location, weekday: 1, startsAt: '08:00:00', endsAt: '14:00:00');
        $this->makeChair($this->organization, $this->location);
        $this->yoga = $this->makeService($this->organization, ['name' => 'Joga', 'duration_min' => 60, 'group_capacity' => 2, 'public' => true]);
        $this->start = CarbonImmutable::parse('next monday', 'Europe/Sarajevo')->addWeeks(2)->setTime(10, 0);
    }

    public function test_guest_without_account_joins_a_direct_group_session_immediately(): void
    {
        $public = app(PublicBookingService::class);
        $provider = $this->engagement->provider_id;

        $a = $public->requestAsGuest($this->location, $this->yoga, $this->start, $provider, 'Gost Prvi', '+387 61 111 222');
        $b = $public->requestAsGuest($this->location, $this->yoga, $this->start, $provider, 'Gost Drugi', '+387 61 333 444');

        $this->assertSame($a->id, $b->id, 'ista sesija');
        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        $this->assertSame(2, AppointmentAttendee::query()->where('appointment_id', $a->id)->count());
        $this->assertNull($a->patient_identity_id, 'termin-sesija nema jednog klijenta');
    }

    public function test_guest_request_for_a_non_group_service_stays_a_staff_confirmed_request(): void
    {
        $single = $this->makeService($this->organization, ['name' => 'Masaza', 'duration_min' => 60, 'public' => true]);
        $appointment = app(PublicBookingService::class)->requestAsGuest($this->location, $single, $this->start, $this->engagement->provider_id, 'Gost Treci', '+387 61 555 666');

        $this->assertSame(AppointmentStatus::Requested, $appointment->status);
    }

    public function test_freed_spot_is_offered_to_the_waiting_attendee_and_accepting_joins_the_session(): void
    {
        $group = app(GroupSessionService::class);
        $public = app(PublicBookingService::class);
        [$p1, $p2] = [PatientIdentity::create([]), PatientIdentity::create([])];
        $end = $this->start->addHour();
        $session = $group->join($this->yoga, $this->location, $this->engagement, $this->start, $end, $p1->id);
        $group->join($this->yoga, $this->location, $this->engagement, $this->start, $end, $p2->id);

        $entry = $public->joinGroupWaitlist($this->location, $this->yoga, $this->start, null, 'Cekalac Test', '+387 61 777 888');
        $this->assertSame(WaitlistStatus::Waiting, $entry->status);

        $known = PatientIdentity::create([]);
        $first = $public->joinGroupWaitlist($this->location, $this->yoga, $this->start, $known);
        $this->assertSame($first->id, $public->joinGroupWaitlist($this->location, $this->yoga, $this->start, $known)->id, 'isti klijent: isti zapis');
        $first->forceFill(['status' => WaitlistStatus::Cancelled])->save();

        $group->leave($session, $p1->id);
        $this->assertSame(WaitlistStatus::Offered, $entry->refresh()->status);

        $joined = app(WaitlistOfferService::class)->accept($entry);
        $this->assertSame($session->id, $joined->id, 'polaznik u postojecoj sesiji, ne novi termin');
        $this->assertSame(2, $group->taken($session));
        $this->assertSame(WaitlistStatus::Booked, $entry->refresh()->status);
        $this->assertSame(2, WaitlistEntry::query()->where('service_id', $this->yoga->id)->count());
    }

    public function test_waitlist_is_only_for_group_services(): void
    {
        $single = $this->makeService($this->organization, ['name' => 'Masaza', 'duration_min' => 60, 'public' => true]);
        $this->expectException(\InvalidArgumentException::class);
        app(PublicBookingService::class)->joinGroupWaitlist($this->location, $single, $this->start, null, 'Gost', '+387 61 000 111');
    }
}
