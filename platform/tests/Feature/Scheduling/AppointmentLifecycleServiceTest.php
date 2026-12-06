<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\InvalidAppointmentTransitionException;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 UX-02 / PX-02: tok prijema confirmed -> checked_in -> in_progress -> completed.
 */
final class AppointmentLifecycleServiceTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_full_reception_flow_keeps_resources_reserved(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina'), $this->tomorrowAt());

        $service = app(AppointmentLifecycleService::class);
        $service->checkIn($appointment);
        $this->assertSame(AppointmentStatus::CheckedIn, $appointment->refresh()->status);

        $service->start($appointment);
        $this->assertSame(AppointmentStatus::InProgress, $appointment->refresh()->status);

        $service->complete($appointment);
        $this->assertSame(AppointmentStatus::Completed, $appointment->refresh()->status);

        // Zavrsen termin i dalje drzi stolicu u svom vremenu — nije oslobodjen kao otkazan.
        $this->assertSame(1, AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
    }

    public function test_confirmed_appointment_can_start_without_explicit_check_in(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina'), $this->tomorrowAt());

        app(AppointmentLifecycleService::class)->start($appointment);

        $this->assertSame(AppointmentStatus::InProgress, $appointment->refresh()->status);
    }

    public function test_invalid_transition_is_rejected_and_status_is_unchanged(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina'), $this->tomorrowAt());

        $service = app(AppointmentLifecycleService::class);
        $service->start($appointment);
        $service->complete($appointment);

        try {
            $service->start($appointment);
            $this->fail('Zavrsen termin ne smije ponovo u "u toku".');
        } catch (InvalidAppointmentTransitionException) {
            $this->assertSame(AppointmentStatus::Completed, $appointment->refresh()->status);
        }
    }

    public function test_transition_is_validated_against_locked_database_state_not_stale_model(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Pacijent'), $this->tomorrowAt());

        // Drugi zahtjev otkaze termin dok prvi jos drzi staru instancu (status confirmed).
        $stale = Appointment::query()->findOrFail($appointment->id);
        app(CancellationService::class)->cancel($appointment->refresh(), offerToWaitlist: false);

        try {
            app(AppointmentLifecycleService::class)->checkIn($stale);
            $this->fail('Otkazan termin ne smije biti pregazen dolaskom.');
        } catch (InvalidAppointmentTransitionException) {
            $this->assertSame(AppointmentStatus::Cancelled, $appointment->refresh()->status);
        }
    }

    public function test_each_transition_is_audited_with_only_from_and_to(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina'), $this->tomorrowAt());

        // Termin nosi opis simptoma iz trijaze; on nikad ne smije u audit kontekst (pravilo 7).
        $appointment->triage_summary = ['symptom_description' => 'jak bol u donjoj vilici'];
        $appointment->save();

        app(AuditLogger::class)->flush();
        app(AppointmentLifecycleService::class)->checkIn($appointment);
        app(AuditLogger::class)->flush();

        $row = DB::table('access_audit_logs')
            ->where('action', 'appointment.status_changed')
            ->where('resource_id', $appointment->id)
            ->first();

        $this->assertNotNull($row);
        $this->assertSame($practice['user']->id, $row->actor_user_id);
        $this->assertSame($practice['organization']->id, $row->acting_organization_id);
        $this->assertSame('scheduling', $row->purpose);

        $context = json_decode(is_string($row->context) ? $row->context : '{}', true);
        $this->assertEquals(['from' => 'confirmed', 'to' => 'checked_in'], $context);
        $this->assertStringNotContainsString('bol', is_string($row->context) ? $row->context : '');
    }
}
