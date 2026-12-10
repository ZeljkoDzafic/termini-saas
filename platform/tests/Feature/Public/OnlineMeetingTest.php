<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Notifications\ReminderMessageComposer;
use App\Domain\OnlineMeetings\MeetingLinkResolver;
use App\Domain\OnlineMeetings\MeetingUrlValidator;
use App\Domain\Scheduling\PatientPortalAppointments;
use App\Filament\Practice\Resources\Services\Pages\CreateService;
use App\Mail\AppointmentConfirmedMail;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Video-sastanak online usluge: validacija linka po platformi, jedinstvena Jitsi soba po terminu i
 * isporuka u potvrdi (email), podsjetniku, .ics i na stranici termina.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class OnlineMeetingTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_validator_requires_https_and_platform_host(): void
    {
        $this->assertTrue(MeetingUrlValidator::isValid('zoom', 'https://us02web.zoom.us/j/123456789?pwd=abc'));
        $this->assertTrue(MeetingUrlValidator::isValid('meet', 'https://meet.google.com/abc-defg-hij'));
        $this->assertTrue(MeetingUrlValidator::isValid('teams', 'https://teams.microsoft.com/l/meetup-join/xyz'));
        $this->assertTrue(MeetingUrlValidator::isValid('jitsi', 'https://jitsi.moj-biznis.ba/soba'));
        $this->assertFalse(MeetingUrlValidator::isValid('zoom', 'http://zoom.us/j/1'), 'samo https');
        $this->assertFalse(MeetingUrlValidator::isValid('zoom', 'https://zoom.us.evil.example/j/1'), 'host mora biti zoom.us');
        $this->assertFalse(MeetingUrlValidator::isValid('zoom', 'https://evil.example/zoom.us'));
        $this->assertFalse(MeetingUrlValidator::isValid('meet', 'https://user:pw@meet.google.com/x'));
        $this->assertFalse(MeetingUrlValidator::isValid('skype', 'https://skype.com/x'));
    }

    public function test_resolver_uses_static_link_or_a_stable_unique_jitsi_room(): void
    {
        config(['meetings.jitsi_base_url' => 'https://meet.example.test']);
        [$practice, $a] = $this->appointment(['online_meeting_provider' => 'jitsi']);
        $b = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Drugi'), $this->tomorrowAt('12:00'));
        $resolver = app(MeetingLinkResolver::class);

        $roomA = $resolver->urlFor($a);
        $this->assertNotNull($roomA);
        $this->assertStringStartsWith('https://meet.example.test/termini-', $roomA);
        $this->assertSame($roomA, $resolver->urlFor($a), 'stabilna soba');
        $this->assertNotSame($roomA, $resolver->urlFor($b), 'soba je jedinstvena po terminu');

        $practice['service']->forceFill(['online_meeting_provider' => 'zoom', 'online_meeting_url' => 'https://zoom.us/j/555'])->save();
        $this->assertSame('https://zoom.us/j/555', $resolver->urlFor(Appointment::query()->findOrFail($a->id)));

        $practice['service']->forceFill(['online_meeting_provider' => null, 'online_meeting_url' => null])->save();
        $this->assertNull($resolver->urlFor(Appointment::query()->findOrFail($a->id)), 'obicna usluga nema link');
    }

    public function test_link_is_sent_in_email_reminder_ics_and_appointment_page(): void
    {
        Mail::fake();
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $practice['service']->forceFill(['online_meeting_provider' => 'meet', 'online_meeting_url' => 'https://meet.google.com/abc-defg-hij'])->save();
        $user = User::query()->create(['email' => 'online-'.uniqid().'@example.test'])->refresh();
        $patient = $this->makePatient($practice['organization'], 'Online Klijent');
        $patient->forceFill(['user_id' => $user->id])->save();

        $appointment = $this->bookFor($practice, $patient, $this->tomorrowAt('10:00'));

        Mail::assertSent(AppointmentConfirmedMail::class, fn (AppointmentConfirmedMail $m): bool => $m->meetingUrl === 'https://meet.google.com/abc-defg-hij'
            && str_contains($m->render(), 'https://meet.google.com/abc-defg-hij'));

        $reminder = app(ReminderMessageComposer::class)->compose($appointment->load('location', 'organization'), 'appointment_reminder_24h');
        $this->assertStringContainsString('https://meet.google.com/abc-defg-hij', $reminder->text);
        $this->assertStringNotContainsString($practice['service']->name, $reminder->text);

        $fresh = Appointment::query()->with(['location', 'organization'])->findOrFail($appointment->id);
        $this->assertStringContainsString("URL:https://meet.google.com/abc-defg-hij\r\n", app(PatientPortalAppointments::class)->ics($fresh));

        app(TenantContext::class)->forget();
        $page = URL::temporarySignedRoute('appointment.respond', now()->addDays(2), ['organization' => $appointment->organization_id, 'appointment' => $appointment->id]);
        $this->get($page)->assertOk()->assertSee('https://meet.google.com/abc-defg-hij', false)->assertSee(__('growth.meeting.join'));
    }

    public function test_service_form_rejects_a_link_that_does_not_match_the_platform(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $base = ['name' => 'Online konsultacija', 'category' => 'consultation', 'booking_mode' => 'direct', 'duration_min' => 30, 'buffer_before_min' => 0, 'buffer_after_min' => 0];

        Livewire::test(CreateService::class)
            ->fillForm([...$base, 'online_meeting_provider' => 'zoom', 'online_meeting_url' => 'https://evil.example/zoom'])
            ->call('create')
            ->assertHasFormErrors(['online_meeting_url']);

        Livewire::test(CreateService::class)
            ->fillForm([...$base, 'online_meeting_provider' => 'zoom', 'online_meeting_url' => 'https://zoom.us/j/777'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('https://zoom.us/j/777', Service::query()->where('name', 'Online konsultacija')->firstOrFail()->online_meeting_url);
    }

    /**
     * @param  array<string, mixed>  $serviceAttributes
     * @return array{0: Practice, 1: Appointment}
     */
    private function appointment(array $serviceAttributes): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $practice['service']->forceFill($serviceAttributes)->save();

        return [$practice, $this->bookFor($practice, $this->makePatient($practice['organization'], 'Klijent'), $this->tomorrowAt('10:00'))];
    }
}
