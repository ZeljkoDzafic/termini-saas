<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Notifications\ReminderMessageComposer;
use App\Domain\Scheduling\PatientResponseService;
use App\Enums\AppointmentStatus;
use App\Models\AppointmentResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-14 — potvrda i otkaz termina linkom iz podsjetnika, bez prijave.
 */
final class PatientResponseLinkTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_reminder_text_contains_signed_link_and_page_shows_no_patient_data(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Tajno Ime'), $this->tomorrowAt('10:30'));

        $message = app(ReminderMessageComposer::class)->compose($appointment->load('location', 'organization'), 'appointment_reminder_24h');
        $link = app(PatientResponseService::class)->link($appointment);

        $this->assertNotNull($link);
        $this->assertStringContainsString($link, $message->text);
        $this->assertStringContainsString('signature=', $link);
        $this->assertStringNotContainsString('Tajno', $message->text);

        app(TenantContext::class)->forget();

        $this->get($link)
            ->assertOk()
            ->assertSee('10:30')
            ->assertSee(__('ui.respond_confirm'))
            ->assertDontSee('Tajno Ime')
            ->assertDontSee($practice['service']->name);
    }

    public function test_whatsapp_template_carries_response_link_only_when_approved_template_is_configured(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Pacijent'), $this->tomorrowAt('10:30'))
            ->load('location', 'organization');
        $composer = app(ReminderMessageComposer::class);

        config(['notifications.channels.whatsapp.template_has_response_link' => false]);
        $without = $composer->compose($appointment, 'appointment_reminder_24h');
        $this->assertCount(2, $without->parameters);

        config(['notifications.channels.whatsapp.template_has_response_link' => true]);
        $with = $composer->compose($appointment, 'appointment_reminder_24h')->parameters;
        $this->assertCount(3, $with);
        $this->assertStringContainsString('signature=', $with[2]);
    }

    public function test_patient_confirms_through_link_and_it_is_audited(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Pacijent'), $this->tomorrowAt());
        app(TenantContext::class)->forget();

        $url = URL::temporarySignedRoute('appointment.respond.confirm', $appointment->slot->start ?? now()->addDay(), [
            'organization' => $appointment->organization_id,
            'appointment' => $appointment->id,
        ]);

        $this->post($url)->assertRedirect();

        app(TenantContext::class)->set($appointment->organization_id);
        $appointment->refresh();
        $this->assertNotNull($appointment->patient_confirmed_at);
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'appointment.patient_confirmed')->where('resource_id', $appointment->id)->exists());
    }

    public function test_patient_cancels_through_link_and_chair_is_released(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        // Rok samostalnog otkaza (24 h po defaultu) bi blokirao termin koji je za manje od dana.
        $practice['location']->forceFill(['patient_cancel_notice_hours' => 0])->save();
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Pacijent'), $this->tomorrowAt());
        app(TenantContext::class)->forget();

        $url = URL::temporarySignedRoute('appointment.respond.cancel', $appointment->slot->start ?? now()->addDay(), [
            'organization' => $appointment->organization_id,
            'appointment' => $appointment->id,
        ]);

        $this->post($url)->assertRedirect();

        app(TenantContext::class)->set($appointment->organization_id);
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->refresh()->status);
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
    }

    public function test_unsigned_or_tampered_link_is_rejected(): void
    {
        $practiceA = $this->makeBookablePractice();
        $this->actAs($practiceA);
        $mine = $this->bookFor($practiceA, $this->makePatient($practiceA['organization'], 'A'), $this->tomorrowAt());

        $practiceB = $this->makeBookablePractice();
        $this->actAs($practiceB);
        $theirs = $this->bookFor($practiceB, $this->makePatient($practiceB['organization'], 'B'), $this->tomorrowAt());
        app(TenantContext::class)->forget();

        $this->get(route('appointment.respond', ['organization' => $mine->organization_id, 'appointment' => $mine->id]))->assertForbidden();

        $signed = (string) app(PatientResponseService::class)->link($mine);
        $tampered = str_replace($mine->id, $theirs->id, $signed);
        $this->get($tampered)->assertForbidden();
    }
}
