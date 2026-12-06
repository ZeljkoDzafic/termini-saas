<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\IndirectBookingService;
use App\Enums\AppointmentStatus;
use App\Models\AppointmentResource;
use App\Models\ProviderBusyInterval;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T304 / ADR-0005: INDIRECT booking je podrazumijevani model. Zahtjev ceka eksplicitnu potvrdu
 * ordinacije prije nego postane 'confirmed', i NE rezervise nijedan resurs dok se ne potvrdi.
 */
final class IndirectBookingServiceTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_request_creates_requested_appointment_without_reserving_any_resource(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $service = $this->makeService($organization, ['booking_mode' => 'indirect']);

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC');
        $end = $start->addMinutes(30);

        $indirect = app(IndirectBookingService::class);
        $appointment = $indirect->request($service, $location, $start, $end, patientIdentityId: null);

        $this->assertSame(AppointmentStatus::Requested, $appointment->status);
        $this->assertSame(0, ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->count());
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $appointment->id)->count());
    }

    public function test_confirm_reserves_resources_and_moves_status_to_confirmed(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $monday = CarbonImmutable::parse('2026-06-01 00:00:00', 'Europe/Sarajevo');
        $this->assertSame(1, $monday->dayOfWeek);
        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $this->makeChair($organization, $location);
        $service = $this->makeService($organization, ['booking_mode' => 'indirect']);

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $end = $start->addMinutes(30);

        $indirect = app(IndirectBookingService::class);
        $appointment = $indirect->request($service, $location, $start, $end, patientIdentityId: null);

        $confirmed = $indirect->confirm($appointment, $service, $location, $engagement, $start, $end);

        $this->assertSame(AppointmentStatus::Confirmed, $confirmed->status);
        $this->assertSame($engagement->provider_id, $confirmed->provider_id);
        $this->assertSame(1, ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
        $this->assertSame(1, AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
    }

    public function test_reject_cancels_requested_appointment_without_ever_reserving_a_resource(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $service = $this->makeService($organization, ['booking_mode' => 'indirect']);
        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC');

        $indirect = app(IndirectBookingService::class);
        $appointment = $indirect->request($service, $location, $start, $start->addMinutes(30), patientIdentityId: null);

        $indirect->reject($appointment, 'no_availability');

        $freshAppointment = $appointment->fresh();
        $this->assertNotNull($freshAppointment);
        $this->assertSame(AppointmentStatus::Cancelled, $freshAppointment->status);
        $this->assertSame(0, ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->count());
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $appointment->id)->count());
    }

    public function test_cannot_confirm_an_already_rejected_request(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $service = $this->makeService($organization, ['booking_mode' => 'indirect']);
        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC');

        $indirect = app(IndirectBookingService::class);
        $appointment = $indirect->request($service, $location, $start, $start->addMinutes(30), patientIdentityId: null);
        $indirect->reject($appointment);

        $this->expectException(RuntimeException::class);
        $indirect->confirm($appointment, $service, $location, $engagement, $start, $start->addMinutes(30));
    }
}
