<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\NoShowService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Domain\Scheduling\WaitlistService;
use App\Enums\AppointmentStatus;
use App\Enums\WaitlistStatus;
use App\Models\AppointmentResource;
use App\Models\PatientIdentity;
use App\Models\ProviderBusyInterval;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T303/T305: BookingService::confirm() rezervise sve obavezne resurse (Ustav §5); otkazivanje i
 * no-show oslobadjaju te resurse i po zelji ponude prvi slot pacijentu na listi cekanja.
 */
final class CancellationAndWaitlistTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_confirm_reserves_provider_and_chair_and_fails_when_no_chair_is_free(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $monday = CarbonImmutable::parse('2026-06-01 00:00:00', 'Europe/Sarajevo');
        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $service = $this->makeService($organization);

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $end = $start->addMinutes(30);

        $booking = app(BookingService::class);

        // Ustav §5: bez ijedne stolice na lokaciji, termin se NE SMIJE potvrditi.
        $this->expectException(SlotNoLongerAvailableException::class);
        $booking->confirm($service, $location, $engagement, $start, $end, patientIdentityId: null);
    }

    public function test_cancellation_frees_resources_and_offers_first_waitlist_match(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');
        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $this->makeChair($organization, $location);
        $service = $this->makeService($organization);

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $end = $start->addMinutes(30);

        $booking = app(BookingService::class);
        $appointment = $booking->confirm($service, $location, $engagement, $start, $end, patientIdentityId: null);

        $this->assertSame(1, ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
        $this->assertSame(1, AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->count());

        $waitlist = app(WaitlistService::class);
        $patientIdentity = PatientIdentity::create([]);
        $entry = $waitlist->join($patientIdentity->id, $service, $location);
        $this->assertSame(WaitlistStatus::Waiting, $entry->status);

        $cancellation = app(CancellationService::class);
        $offered = $cancellation->cancel($appointment, 'patient_request');

        $freshAppointment = $appointment->fresh();
        $this->assertNotNull($freshAppointment);
        $this->assertSame(AppointmentStatus::Cancelled, $freshAppointment->status);
        $this->assertSame(0, ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->where('active', true)->count(), 'Otkazivanje mora osloboditi zauzece pruzaoca.');
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->count(), 'Otkazivanje mora osloboditi rezervaciju resursa.');

        $this->assertNotNull($offered, 'Prvi kandidat sa liste cekanja mora dobiti ponudu kad se termin oslobodi.');
        $this->assertSame($entry->id, $offered->id);
        $freshOffered = $offered->fresh();
        $this->assertNotNull($freshOffered);
        $this->assertSame(WaitlistStatus::Offered, $freshOffered->status);
    }

    public function test_no_show_frees_resources_same_as_cancellation(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');
        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $this->makeChair($organization, $location);
        $service = $this->makeService($organization);

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $end = $start->addMinutes(30);

        $booking = app(BookingService::class);
        $appointment = $booking->confirm($service, $location, $engagement, $start, $end, patientIdentityId: null);

        $noShow = app(NoShowService::class);
        $noShow->markNoShow($appointment);

        $freshAppointment = $appointment->fresh();
        $this->assertNotNull($freshAppointment);
        $this->assertSame(AppointmentStatus::NoShow, $freshAppointment->status);
        $this->assertSame(0, ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
    }
}
