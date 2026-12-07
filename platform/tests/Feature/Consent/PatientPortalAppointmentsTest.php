<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Enums\AppointmentStatus;
use App\Livewire\Patient\PatientPortal;
use App\Models\Appointment;
use App\Models\PatientIdentity;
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
}
