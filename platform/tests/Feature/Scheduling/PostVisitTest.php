<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Notifications\ReminderMessageComposer;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\PostVisitService;
use App\Models\Appointment;
use App\Models\Review;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Poslije posjete: zahvalnica sa linkom, ocjena bez prijave, Google za zadovoljne, upute iza linka.
 */
final class PostVisitTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    private function completed(): Appointment
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $practice['location']->forceFill(['google_review_url' => 'https://g.page/r/demo/review'])->save();
        $practice['service']->forceFill(['aftercare_instructions' => 'Ne jedite dva sata.'])->save();
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Ocjena Pacijent'), $this->tomorrowAt('10:00'));
        $lifecycle = app(AppointmentLifecycleService::class);
        $lifecycle->start($appointment);
        $lifecycle->complete($appointment);

        return $appointment->refresh();
    }

    public function test_message_has_link_but_no_procedure_or_aftercare(): void
    {
        $appointment = $this->completed();
        $message = app(ReminderMessageComposer::class)->compose($appointment->load('location', 'organization', 'service'), PostVisitService::TEMPLATE);

        $this->assertStringContainsString('/ocjena/', $message->text);
        $this->assertStringContainsString('signature=', $message->text);
        $this->assertStringNotContainsString('Ne jedite', $message->text);
        $this->assertStringNotContainsString((string) $appointment->service?->name, $message->text);
    }

    public function test_due_selects_recent_completed_visits_once(): void
    {
        $appointment = $this->completed();
        $later = CarbonImmutable::instance($appointment->slot->end ?? now())->addHours(3);

        $this->assertTrue(app(PostVisitService::class)->due($later)->contains('id', $appointment->id));

        app(PostVisitService::class)->send($appointment);
        $this->assertFalse(app(PostVisitService::class)->due($later)->contains('id', $appointment->id));
    }

    public function test_patient_rates_through_signed_link_and_sees_google_and_aftercare(): void
    {
        $appointment = $this->completed();
        $link = app(PostVisitService::class)->link($appointment);
        app(TenantContext::class)->forget();

        $this->get($link)->assertOk()->assertSee(__('ui.review_title'))->assertSee('Ne jedite dva sata.')->assertDontSee('Ocjena Pacijent');
        $this->post($link, ['rating' => 5, 'comment' => 'Odlično'])->assertRedirect();
        $this->get($link)->assertOk()->assertSee(__('ui.review_thanks'))->assertSee('https://g.page/r/demo/review', false);

        $review = Review::withoutTenantScope()->where('appointment_id', $appointment->id)->sole();
        $this->assertTrue($review->verified_visit);

        // Drugi pokusaj ne pravi drugu recenziju.
        $this->post($link, ['rating' => 1]);
        $this->assertSame(1, Review::withoutTenantScope()->where('appointment_id', $appointment->id)->count());
    }

    public function test_unsigned_link_is_forbidden(): void
    {
        $appointment = $this->completed();
        app(TenantContext::class)->forget();

        $this->get('/ocjena/'.$appointment->organization_id.'/'.$appointment->id)->assertForbidden();
    }
}
