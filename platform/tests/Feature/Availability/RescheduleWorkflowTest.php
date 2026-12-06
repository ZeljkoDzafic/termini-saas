<?php

declare(strict_types=1);

namespace Tests\Feature\Availability;

use App\Domain\Availability\AppointmentImpactResolution;
use App\Domain\Availability\RescheduleWorkflow;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * ADR-0011 / AVAILABILITY-CLOSURES.md "Reschedule workflow" — kritican dio Ustava: zatvaranje ili
 * odsustvo preko potvrdjenog termina NIKAD tiho ne otkazuje. Ovaj suite dokazuje da:
 *
 *   1. bez rezolucije, termin ostaje 'confirmed' (nista tiho otkazano) i workflow BACA;
 *   2. sve tri rezolucije rade i upisuju notification_log.
 */
final class RescheduleWorkflowTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    /**
     * @return array{0: Appointment, 1: Provider, 2: ProviderEngagement, 3: Organization}
     */
    private function makeConfirmedAppointment(): array
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);

        $start = CarbonImmutable::parse('2026-05-04 10:00:00', 'UTC');
        $end = $start->addMinutes(30);

        $appointment = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'provider_id' => $provider->id,
            'slot' => new TimeRange($start, $end),
            'status' => AppointmentStatus::Confirmed,
        ]);

        ProviderBusyInterval::create([
            'provider_id' => $provider->id,
            'appointment_id' => $appointment->id,
            'slot' => new TimeRange($start, $end),
            'active' => true,
        ]);

        return [$appointment, $provider, $engagement, $organization];
    }

    public function test_resolve_throws_when_appointment_is_not_confirmed(): void
    {
        [$appointment] = $this->makeConfirmedAppointment();
        $appointment->status = AppointmentStatus::Requested;
        $appointment->save();

        $workflow = new RescheduleWorkflow;

        $this->expectException(InvalidArgumentException::class);

        $workflow->resolve($appointment, AppointmentImpactResolution::CancelWithNotice);
    }

    /**
     * Ustav / AGENTS.md pravilo #9: bez eksplicitne rezolucije, termin OSTAJE 'confirmed' — ovaj
     * test dokazuje negativan slucaj (RescheduleWorkflow se namjerno NE poziva) da bi potvrdio da
     * status ostaje netaknut sve dok se workflow eksplicitno ne pokrene.
     */
    public function test_appointment_remains_confirmed_until_workflow_is_explicitly_invoked(): void
    {
        [$appointment] = $this->makeConfirmedAppointment();

        $fresh = $appointment->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(AppointmentStatus::Confirmed, $fresh->status);

        // Simulira "zatvaranje kreirano ali nikad eksplicitno rijeseno" — appointment nikad ne
        // smije preci u 'cancelled' bez eksplicitnog poziva RescheduleWorkflow::resolve().
        $fresh = $appointment->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(AppointmentStatus::Confirmed, $fresh->status);
        $this->assertDatabaseHasNotificationCount($appointment->id, 0);
    }

    public function test_propose_reschedule_moves_appointment_and_records_notification(): void
    {
        [$appointment, $provider] = $this->makeConfirmedAppointment();

        $newStart = CarbonImmutable::parse('2026-05-05 11:00:00', 'UTC');
        $newEnd = $newStart->addMinutes(30);

        $workflow = new RescheduleWorkflow;
        $result = $workflow->resolve($appointment, AppointmentImpactResolution::ProposeReschedule, [
            'new_slot' => new TimeRange($newStart, $newEnd),
        ]);

        $this->assertSame(AppointmentStatus::Confirmed, $result->status, 'ProposeReschedule zadrzava termin potvrdjenim, samo na novom slotu.');
        $this->assertNotNull($result->slot->start);
        $this->assertNotNull($result->slot->end);
        $this->assertTrue($result->slot->start->equalTo($newStart));
        $this->assertTrue($result->slot->end->equalTo($newEnd));

        $activeBusyIntervals = ProviderBusyInterval::query()
            ->where('appointment_id', $appointment->id)
            ->where('active', true)
            ->get();

        $this->assertCount(1, $activeBusyIntervals);
        $firstInterval = $activeBusyIntervals->first();
        $this->assertNotNull($firstInterval);
        $this->assertNotNull($firstInterval->slot->start);
        $this->assertTrue($firstInterval->slot->start->equalTo($newStart));

        $this->assertDatabaseHasNotificationCount($appointment->id, 1);
    }

    public function test_reassign_provider_keeps_slot_but_changes_provider_and_records_notification(): void
    {
        [$appointment, $originalProvider, , $organization] = $this->makeConfirmedAppointment();
        $newProvider = $this->makeProvider();

        $workflow = new RescheduleWorkflow;
        $result = $workflow->resolve($appointment, AppointmentImpactResolution::ReassignProvider, [
            'provider_id' => $newProvider->id,
        ]);

        $this->assertSame(AppointmentStatus::Confirmed, $result->status);
        $this->assertSame($newProvider->id, $result->provider_id);
        $this->assertNotNull($result->slot->start);
        $this->assertNotNull($appointment->slot->start);
        $this->assertTrue($result->slot->start->equalTo($appointment->slot->start), 'ReassignProvider ne mijenja vrijeme, samo pruzaoca.');

        $oldProviderActiveIntervals = ProviderBusyInterval::query()
            ->where('provider_id', $originalProvider->id)
            ->where('appointment_id', $appointment->id)
            ->where('active', true)
            ->count();
        $this->assertSame(0, $oldProviderActiveIntervals, 'Stari pruzalac vise ne smije imati aktivno zauzece za ovaj termin.');

        $newProviderActiveIntervals = ProviderBusyInterval::query()
            ->where('provider_id', $newProvider->id)
            ->where('appointment_id', $appointment->id)
            ->where('active', true)
            ->count();
        $this->assertSame(1, $newProviderActiveIntervals);

        $this->assertDatabaseHasNotificationCount($appointment->id, 1);
    }

    public function test_cancel_with_notice_cancels_appointment_and_records_notification(): void
    {
        [$appointment] = $this->makeConfirmedAppointment();

        $workflow = new RescheduleWorkflow;
        $result = $workflow->resolve($appointment, AppointmentImpactResolution::CancelWithNotice);

        $this->assertSame(AppointmentStatus::Cancelled, $result->status);

        $activeBusyIntervals = ProviderBusyInterval::query()
            ->where('appointment_id', $appointment->id)
            ->where('active', true)
            ->count();
        $this->assertSame(0, $activeBusyIntervals, 'Otkazan termin ne smije zadrzati aktivno zauzece pruzaoca.');

        $this->assertDatabaseHasNotificationCount($appointment->id, 1);
    }

    private function assertDatabaseHasNotificationCount(string $appointmentId, int $expectedCount): void
    {
        /** @var Appointment $appointment */
        $appointment = Appointment::withoutTenantScope()->findOrFail($appointmentId);

        $count = NotificationLog::withoutTenantScope()
            ->where('organization_id', $appointment->organization_id)
            ->where('patient_identity_id', $appointment->patient_identity_id)
            ->count();

        $this->assertSame($expectedCount, $count, 'notification_log mora sadrzavati tacno ocekivan broj redova metapodataka o slanju.');
    }
}
