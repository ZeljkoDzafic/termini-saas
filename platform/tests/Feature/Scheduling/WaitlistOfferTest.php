<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Messaging\ClientMessageSender;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\NoShowService;
use App\Domain\Scheduling\WaitlistOfferService;
use App\Domain\Scheduling\WaitlistService;
use App\Enums\AppointmentStatus;
use App\Enums\WaitlistStatus;
use App\Filament\Practice\Resources\WaitlistEntries\Pages\ListWaitlistEntries;
use App\Models\Appointment;
use App\Models\PatientIdentity;
use App\Models\WaitlistEntry;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Feature\Crm\Support\RecordingClientMessageSender;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Lista cekanja: automatska ponuda oslobodjenog termina (otkaz ili nedolazak), prihvatanje i
 * odbijanje potpisanim linkom, istek ponude i prelazak na sljedeceg kandidata.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class WaitlistOfferTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    private RecordingClientMessageSender $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sender = new RecordingClientMessageSender;
        $this->app->instance(ClientMessageSender::class, $this->sender);
        RateLimiter::clear('public');
    }

    public function test_cancelled_future_appointment_is_offered_to_first_candidate_with_signed_link(): void
    {
        [$practice, $appointment, $first, $second] = $this->scenario();

        app(CancellationService::class)->cancel($appointment, 'patient_request');

        $first->refresh();
        $second->refresh();
        $this->assertSame(WaitlistStatus::Offered, $first->status);
        $this->assertSame(WaitlistStatus::Waiting, $second->status);
        $this->assertNotNull($first->offered_slot?->start);
        $this->assertTrue($first->offered_slot->start->equalTo($this->tomorrowAt('10:00')));
        $this->assertSame($practice['provider']->id, $first->offered_provider_id);
        $this->assertTrue($first->offer_notified);
        $this->assertTrue($first->offer_expires_at?->isFuture() === true);

        $this->assertCount(1, $this->sender->sent);
        $this->assertSame($first->patient_identity_id, $this->sender->sent[0]['patient']);
        $this->assertStringContainsString('signature=', $this->sender->sent[0]['text']);
        $this->assertStringContainsString('/lista-cekanja/', $this->sender->sent[0]['text']);
    }

    public function test_no_show_also_offers_the_slot_and_preferred_range_is_respected(): void
    {
        [$practice, $appointment] = $this->scenario(withCandidates: false);
        $service = $practice['service'];
        $afternoon = new TimeRange($this->tomorrowAt('14:00'), $this->tomorrowAt('16:00'));
        $morning = new TimeRange($this->tomorrowAt('08:00'), $this->tomorrowAt('11:00'));
        $waitlist = app(WaitlistService::class);
        $late = $waitlist->join($this->patient($practice, 'Poslijepodne')->id, $service, $practice['location'], $afternoon, priority: 9);
        $early = $waitlist->join($this->patient($practice, 'Prijepodne')->id, $service, $practice['location'], $morning);

        app(NoShowService::class)->markNoShow($appointment);

        $this->assertSame(WaitlistStatus::Waiting, $late->refresh()->status, 'zeljeni period ne obuhvata termin');
        $this->assertSame(WaitlistStatus::Offered, $early->refresh()->status);
    }

    public function test_priority_decides_before_age(): void
    {
        [$practice, $appointment] = $this->scenario(withCandidates: false);
        $waitlist = app(WaitlistService::class);
        $old = $waitlist->join($this->patient($practice, 'Stari')->id, $practice['service'], $practice['location']);
        $vip = $waitlist->join($this->patient($practice, 'Prioritet')->id, $practice['service'], $practice['location'], priority: 5);

        app(CancellationService::class)->cancel($appointment);

        $this->assertSame(WaitlistStatus::Offered, $vip->refresh()->status);
        $this->assertSame(WaitlistStatus::Waiting, $old->refresh()->status);
    }

    public function test_undelivered_message_keeps_offer_but_flags_it_for_staff(): void
    {
        [, $appointment, $first] = $this->scenario();
        $this->sender->succeed = false;

        app(CancellationService::class)->cancel($appointment);

        $first->refresh();
        $this->assertSame(WaitlistStatus::Offered, $first->status);
        $this->assertFalse($first->offer_notified);
    }

    public function test_client_accepts_through_link_and_gets_the_appointment(): void
    {
        [$practice, $appointment, $first] = $this->scenario();
        app(CancellationService::class)->cancel($appointment);
        $first->refresh();
        $link = (string) app(WaitlistOfferService::class)->link($first);
        app(TenantContext::class)->forget();

        $this->get($link)->assertOk()->assertSee(__('growth.waitlist.accept'))->assertDontSee($practice['service']->name)->assertDontSee('Prvi');
        $this->post($this->signed('waitlist.offer.accept', $first))->assertRedirect();

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(WaitlistStatus::Booked, $first->refresh()->status);
        $booked = Appointment::query()->where('patient_identity_id', $first->patient_identity_id)->where('status', AppointmentStatus::Confirmed->value)->firstOrFail();
        $this->assertNotNull($booked->slot->start);
        $this->assertTrue($booked->slot->start->equalTo($this->tomorrowAt('10:00')));
    }

    public function test_accept_fails_cleanly_when_slot_was_taken_meanwhile(): void
    {
        [$practice, $appointment, $first] = $this->scenario();
        app(CancellationService::class)->cancel($appointment);
        $this->bookFor($practice, $this->patient($practice, 'Preteklo'), $this->tomorrowAt('10:00'));
        app(TenantContext::class)->forget();

        $this->post($this->signed('waitlist.offer.accept', $first->refresh()))->assertRedirect();

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(WaitlistStatus::Offered, $first->refresh()->status, 'ponuda ostaje do isteka; nema duplog termina');
        $this->assertSame(1, Appointment::query()->where('status', AppointmentStatus::Confirmed->value)->count());
    }

    public function test_decline_and_expiry_pass_the_slot_to_the_next_candidate(): void
    {
        [$practice, $appointment, $first, $second] = $this->scenario();
        app(CancellationService::class)->cancel($appointment);
        app(TenantContext::class)->forget();

        $this->post($this->signed('waitlist.offer.decline', $first->refresh()))->assertRedirect();

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(WaitlistStatus::Waiting, $first->refresh()->status, 'odbijanje: ostaje na listi');
        $this->assertSame(WaitlistStatus::Offered, $second->refresh()->status);
        $this->assertCount(2, $this->sender->sent);

        // Drugom kandidatu istice rok: prvi je vec odbio ovaj termin pa mu se ne nudi ponovo.
        $second->forceFill(['offer_expires_at' => CarbonImmutable::now()->subMinute()])->save();
        $this->assertSame(1, app(WaitlistOfferService::class)->expireStale());
        $this->assertSame(WaitlistStatus::Expired, $second->refresh()->status);
        $this->assertSame(WaitlistStatus::Waiting, $first->refresh()->status, 'klijent koji je odbio isti termin ne dobija ga ponovo');
        $this->assertCount(2, $this->sender->sent);
    }

    public function test_tampered_or_foreign_links_are_rejected(): void
    {
        [$practiceA, $appointmentA, $entryA] = $this->scenario();
        app(CancellationService::class)->cancel($appointmentA);
        [$practiceB, $appointmentB, $entryB] = $this->scenario();
        app(CancellationService::class)->cancel($appointmentB);
        app(TenantContext::class)->forget();

        $this->get(route('waitlist.offer', ['organization' => $practiceA['organization']->id, 'entry' => $entryA->id]))->assertForbidden();

        $own = URL::temporarySignedRoute('waitlist.offer', now()->addHour(), ['organization' => $practiceA['organization']->id, 'entry' => $entryB->id]);
        $this->get($own)->assertNotFound();
        $this->assertSame($practiceB['organization']->id, $entryB->organization_id);
    }

    public function test_panel_lists_entries_and_cancels_them(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        [$practice, , $first] = $this->scenario();
        $this->actAs($practice);

        Livewire::test(ListWaitlistEntries::class)
            ->assertCanSeeTableRecords([$first])
            ->callTableAction('cancel', $first);

        $this->assertSame(WaitlistStatus::Cancelled, $first->refresh()->status);
    }

    /**
     * @return array{0: Practice, 1: Appointment, 2: WaitlistEntry, 3: WaitlistEntry}
     */
    private function scenario(bool $withCandidates = true): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->patient($practice, 'Postojeci'), $this->tomorrowAt('10:00'));
        $waitlist = app(WaitlistService::class);
        $first = $withCandidates ? $waitlist->join($this->patient($practice, 'Prvi')->id, $practice['service'], $practice['location']) : null;
        $second = $withCandidates ? $waitlist->join($this->patient($practice, 'Drugi')->id, $practice['service'], $practice['location']) : null;

        if ($first instanceof WaitlistEntry && $second instanceof WaitlistEntry) {
            // Stabilan redoslijed upisa i bez razmaka u vremenu.
            $first->forceFill(['created_at' => now()->subMinutes(10)])->save();
            $second->forceFill(['created_at' => now()->subMinutes(5)])->save();

            return [$practice, $appointment, $first, $second];
        }

        return [$practice, $appointment, new WaitlistEntry, new WaitlistEntry];
    }

    /**
     * @param  Practice  $practice
     */
    private function patient(array $practice, string $name): PatientIdentity
    {
        return $this->makePatient($practice['organization'], $name);
    }

    private function signed(string $route, WaitlistEntry $entry): string
    {
        return URL::temporarySignedRoute($route, CarbonImmutable::now()->addHours(2), ['organization' => $entry->organization_id, 'entry' => $entry->id]);
    }
}
