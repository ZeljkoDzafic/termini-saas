<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Scheduling\PatientResponseService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Samouslugni link iz poruke: otkaz i pomjeranje termina po pravilima lokacije (rok, ukljucenost,
 * najveci broj pomjeranja), bez prijave, potpisanim linkom.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class ClientSelfServiceTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('public');
    }

    public function test_cancel_through_link_is_blocked_inside_the_notice_window(): void
    {
        [$practice, $appointment] = $this->bookedAppointment(['patient_cancel_notice_hours' => 72]);

        $this->post($this->signed('appointment.respond.cancel', $appointment))->assertRedirect();

        $this->assertSame(AppointmentStatus::Confirmed, $this->reload($appointment, $practice)->status);
    }

    public function test_cancel_through_link_works_when_notice_has_passed_and_page_hides_button_otherwise(): void
    {
        [$practice, $appointment] = $this->bookedAppointment(['patient_cancel_notice_hours' => 0]);

        $this->get($this->signed('appointment.respond', $appointment))->assertOk()->assertSee(__('ui.respond_cancel'));
        $this->post($this->signed('appointment.respond.cancel', $appointment))->assertRedirect();

        $this->assertSame(AppointmentStatus::Cancelled, $this->reload($appointment, $practice)->status);
    }

    public function test_business_can_disable_self_service_cancel(): void
    {
        [$practice, $appointment] = $this->bookedAppointment(['patient_cancel_notice_hours' => 0, 'patient_self_cancel' => false]);

        $this->get($this->signed('appointment.respond', $appointment))->assertOk()->assertSee(__('growth.respond.cancel_blocked'));
        $this->post($this->signed('appointment.respond.cancel', $appointment))->assertRedirect();

        $this->assertSame(AppointmentStatus::Confirmed, $this->reload($appointment, $practice)->status);
    }

    public function test_client_reschedules_through_link_and_it_is_counted_and_audited(): void
    {
        [$practice, $appointment] = $this->bookedAppointment(['patient_reschedule_notice_hours' => 0, 'patient_max_reschedules' => 2]);
        $newStart = $this->tomorrowAt('13:00');

        $page = $this->get($this->signed('appointment.reschedule', $appointment))->assertOk();
        $page->assertSee(__('growth.reschedule.submit'));

        $response = $this->post($this->signed('appointment.reschedule.store', $appointment), ['slot' => $newStart->toIso8601String()]);
        $response->assertRedirect();

        $moved = $this->reload($appointment, $practice);
        $this->assertNotNull($moved->slot->start);
        $this->assertTrue($moved->slot->start->equalTo($newStart));
        $this->assertSame(1, $moved->reschedule_count);
        $this->assertNull($moved->patient_confirmed_at);
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'appointment.patient_rescheduled')->where('resource_id', $appointment->id)->exists());
    }

    public function test_slot_outside_public_offer_is_rejected(): void
    {
        [$practice, $appointment] = $this->bookedAppointment(['patient_reschedule_notice_hours' => 0]);
        $original = $this->reload($appointment, $practice)->slot->start;

        // 22:00 je izvan radnog vremena (08-16): nije u javnoj ponudi.
        $this->post($this->signed('appointment.reschedule.store', $appointment), ['slot' => $this->tomorrowAt('22:00')->toIso8601String()])
            ->assertRedirect();
        $this->post($this->signed('appointment.reschedule.store', $appointment), ['slot' => 'nije-datum'])->assertRedirect();

        $after = $this->reload($appointment, $practice);
        $this->assertNotNull($original);
        $this->assertNotNull($after->slot->start);
        $this->assertTrue($after->slot->start->equalTo($original));
        $this->assertSame(0, $after->reschedule_count);
    }

    public function test_reschedule_limit_and_notice_window_and_switch_are_enforced(): void
    {
        [$practice, $appointment] = $this->bookedAppointment(['patient_reschedule_notice_hours' => 0, 'patient_max_reschedules' => 1]);

        $this->post($this->signed('appointment.reschedule.store', $appointment), ['slot' => $this->tomorrowAt('13:00')->toIso8601String()])->assertRedirect();
        $this->assertSame(1, $this->reload($appointment, $practice)->reschedule_count);

        // Drugo pomjeranje preko limita.
        $this->post($this->signed('appointment.reschedule.store', $appointment), ['slot' => $this->tomorrowAt('14:00')->toIso8601String()])->assertRedirect();
        $this->assertSame(1, $this->reload($appointment, $practice)->reschedule_count);

        [$practice2, $second] = $this->bookedAppointment(['patient_reschedule_notice_hours' => 720]);
        $this->assertFalse($this->canReschedule($second, $practice2), 'rok pomjeranja je istekao');

        [$practice3, $third] = $this->bookedAppointment(['patient_reschedule_notice_hours' => 0, 'patient_self_reschedule' => false]);
        $this->assertFalse($this->canReschedule($third, $practice3), 'biznis je iskljucio pomjeranje');
    }

    public function test_tenant_cannot_reach_another_tenants_appointment_with_own_signature(): void
    {
        [, $mine] = $this->bookedAppointment(['patient_reschedule_notice_hours' => 0]);
        [, $theirs] = $this->bookedAppointment(['patient_reschedule_notice_hours' => 0]);

        $url = URL::temporarySignedRoute('appointment.reschedule', now()->addDay(), ['organization' => $mine->organization_id, 'appointment' => $theirs->id]);

        $this->get($url)->assertNotFound();
        $this->get(route('appointment.reschedule', ['organization' => $mine->organization_id, 'appointment' => $mine->id]))->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $locationRules  upisuje se direktno u DB (modeli iz fixture-a nemaju DB default vrijednosti u memoriji)
     * @return array{0: Practice, 1: Appointment}
     */
    private function bookedAppointment(array $locationRules): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $practice['location']->forceFill($locationRules)->save();
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Klijent'), $this->tomorrowAt('10:00'));
        app(TenantContext::class)->forget();

        return [$practice, $appointment];
    }

    /**
     * @param  Practice  $practice
     */
    private function reload(Appointment $appointment, array $practice): Appointment
    {
        return app(TenantContext::class)->runFor($practice['organization']->id, fn (): Appointment => Appointment::query()->findOrFail($appointment->id));
    }

    /**
     * @param  Practice  $practice
     */
    private function canReschedule(Appointment $appointment, array $practice): bool
    {
        return app(TenantContext::class)->runFor($practice['organization']->id, fn (): bool => PatientResponseService::canReschedule(Appointment::query()->with('location')->findOrFail($appointment->id)));
    }

    private function signed(string $route, Appointment $appointment): string
    {
        return URL::temporarySignedRoute($route, CarbonImmutable::now()->addDays(2), ['organization' => $appointment->organization_id, 'appointment' => $appointment->id]);
    }
}
