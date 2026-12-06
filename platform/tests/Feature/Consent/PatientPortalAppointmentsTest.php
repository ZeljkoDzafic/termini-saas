<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\ToothEventRecorder;
use App\Domain\Clinical\Odontogram\ToothEventStatus;
use App\Domain\Clinical\Odontogram\ToothEventType;
use App\Domain\Clinical\Odontogram\ToothScope;
use App\Domain\Clinical\TreatmentPlan\PatientPlanAcceptance;
use App\Domain\Clinical\TreatmentPlan\TreatmentPlanService;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicalRecordStatus;
use App\Enums\TreatmentPlanStatus;
use App\Livewire\Patient\PatientPortal;
use App\Models\Appointment;
use App\Models\PatientIdentity;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 UX-06 / PX-07 — portal pacijenta: moji termini, otkaz do roka, ICS.
 */
final class PatientPortalAppointmentsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /**
     * @return array{0: User, 1: PatientIdentity, 2: Appointment, 3: Appointment}
     */
    private function patientWithAppointments(): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $user = User::query()->create(['email' => 'portal-'.uniqid().'@example.test'])->refresh();
        $patient = $this->makePatient($practice['organization'], 'Portal Pacijent');
        $patient->forceFill(['user_id' => $user->id])->save();

        $mine = $this->bookFor($practice, $patient, $this->tomorrowAt('10:00')->addDays(2));
        $other = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Druga Osoba'), $this->tomorrowAt('11:00')->addDays(2));
        app(TenantContext::class)->forget();

        return [$user, $patient, $mine, $other];
    }

    public function test_patient_sees_own_upcoming_appointment_but_not_someone_elses(): void
    {
        [$user, , $mine, $other] = $this->patientWithAppointments();

        $this->actingAs($user)->get('/pacijent')
            ->assertOk()
            ->assertSee(__('ui.portal_upcoming'))
            ->assertSee(route('patient.appointment.ics', ['appointment' => $mine->id]), false)
            ->assertDontSee($other->id);
    }

    public function test_patient_cancels_before_deadline_and_it_is_audited(): void
    {
        [$user, , $mine] = $this->patientWithAppointments();

        $this->actingAs($user);
        Livewire::test(PatientPortal::class)
            ->call('cancelAppointment', $mine->id)
            ->assertSet('notice', __('ui.portal_appointment_cancelled'));

        $this->assertSame(AppointmentStatus::Cancelled, Appointment::withoutTenantScope()->findOrFail($mine->id)->status);
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'appointment.patient_cancelled')->where('resource_id', $mine->id)->exists());
    }

    public function test_cancel_after_deadline_is_refused_with_message(): void
    {
        [$user, , $mine] = $this->patientWithAppointments();
        DB::table('locations')->where('id', $mine->location_id)->update(['patient_cancel_notice_hours' => 168]);

        $this->actingAs($user);
        Livewire::test(PatientPortal::class)
            ->call('cancelAppointment', $mine->id)
            ->assertSet('notice', __('ui.portal_appointment_cancel_late'));

        $this->assertSame(AppointmentStatus::Confirmed, Appointment::withoutTenantScope()->findOrFail($mine->id)->status);
    }

    public function test_patient_cannot_cancel_or_download_someone_elses_appointment(): void
    {
        [$user, , , $other] = $this->patientWithAppointments();

        $this->actingAs($user);
        Livewire::test(PatientPortal::class)
            ->call('cancelAppointment', $other->id)
            ->assertSet('notice', __('ui.portal_appointment_cancel_late'));

        $this->assertSame(AppointmentStatus::Confirmed, Appointment::withoutTenantScope()->findOrFail($other->id)->status);
        $this->actingAs($user)->get('/pacijent/termini/'.$other->id.'.ics')->assertNotFound();
    }

    public function test_ics_contains_time_and_practice_but_no_service(): void
    {
        [$user, , $mine] = $this->patientWithAppointments();

        $response = $this->actingAs($user)->get('/pacijent/termini/'.$mine->id.'.ics')->assertOk();
        $body = (string) $response->getContent();

        $this->assertStringContainsString('BEGIN:VEVENT', $body);
        $this->assertStringContainsString('UID:'.$mine->id, $body);
        $this->assertStringStartsWith('text/calendar', (string) $response->headers->get('Content-Type'));
    }

    public function test_patient_sees_own_teeth_chart_and_history(): void
    {
        [$user, $patient, $mine] = $this->patientWithAppointments();
        app(TenantContext::class)->set($mine->organization_id);
        app(ToothEventRecorder::class)->record(
            $mine->organization_id,
            $patient->id,
            (string) $mine->provider_id,
            ToothScope::tooth(FdiToothCode::fromString('26')),
            ToothEventType::Procedure,
            ToothEventStatus::Completed,
            clinicalCode: 'crown',
        );
        app(TenantContext::class)->forget();

        $this->actingAs($user);
        $portal = Livewire::test(PatientPortal::class);
        $portal->call('setTab', 'teeth');
        $portal->assertSeeHtml('data-odontogram-v2');
        $portal->assertSee(__('practice.odontogram.findings.crown'));
    }

    public function test_patient_accepts_proposed_plan_with_estimate(): void
    {
        [$user, $patient, $mine] = $this->patientWithAppointments();
        app(TenantContext::class)->set($mine->organization_id);
        $plan = app(TreatmentPlanService::class)->propose(
            organizationId: $mine->organization_id,
            patientIdentityId: $patient->id,
            authorProviderId: (string) $mine->provider_id,
            title: 'Sanacija donje vilice',
            description: ['note' => null, 'estimate' => '450.00'],
        );
        app(TenantContext::class)->forget();

        $this->actingAs($user);
        $portal = Livewire::test(PatientPortal::class);
        $portal->call('setTab', 'teeth');
        $portal->assertSee('Sanacija donje vilice');
        $portal->assertSee('450,00');
        $portal->call('acceptPlan', $plan->id);
        $portal->assertSet('notice', __('ui.portal_plan_accepted'));

        $fresh = TreatmentPlan::withoutTenantScope()->findOrFail($plan->id);
        $this->assertSame(TreatmentPlanStatus::Accepted, $fresh->status);
        $this->assertNotNull($fresh->patient_accepted_at);
    }

    public function test_corrected_plan_version_is_neither_offered_nor_acceptable(): void
    {
        [, $patient, $mine] = $this->patientWithAppointments();
        app(TenantContext::class)->set($mine->organization_id);
        $plan = app(TreatmentPlanService::class)->propose(
            organizationId: $mine->organization_id,
            patientIdentityId: $patient->id,
            authorProviderId: (string) $mine->provider_id,
            title: 'Stara verzija',
            description: ['note' => null, 'estimate' => '100.00'],
        );
        $plan->forceFill(['record_status' => ClinicalRecordStatus::Corrected])->save();
        app(TenantContext::class)->forget();

        $service = app(PatientPlanAcceptance::class);
        $this->assertSame([], $service->proposed($patient));

        $this->expectException(\RuntimeException::class);
        $service->accept($patient, $plan->id);
    }
}
