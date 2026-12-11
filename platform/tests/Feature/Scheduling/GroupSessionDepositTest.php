<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Billing\Gateway\GatewayCallbackResult;
use App\Domain\Billing\Gateway\OnlinePaymentService;
use App\Domain\Billing\PriceItemService;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\GroupSessionService;
use App\Domain\Scheduling\PublicBookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\AppointmentStatus;
use App\Enums\DepositStatus;
use App\Enums\DepositType;
use App\Http\Controllers\Public\DepositPaymentController;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\AppointmentDeposit;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * ADR T-0001 korak 4: depozit za grupne termine je po polazniku. Mjesto se drzi (`pending_deposit`) i racuna u kapacitet do
 * uplate; uplata ga potvrdjuje, istek oslobadja, a otkazivanje/nedolazak razrjesavaju depozit po pravilu lokacije.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class GroupSessionDepositTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /**
     * @return Practice
     */
    private function groupPractice(int $capacity = 2): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'g-'.Str::lower(Str::random(10)), 'patient_cancel_notice_hours' => 24])->save();
        $practice['service']->forceFill(['public' => true, 'group_capacity' => $capacity, 'deposit_type' => DepositType::Fixed->value, 'deposit_value' => '20'])->save();
        app(PriceItemService::class)->create($practice['organization'], ['name' => 'Cijena', 'price_type' => 'fixed', 'amount_min' => '50', 'service_id' => $practice['service']->id, 'currency' => 'BAM']);
        config([
            'payments.default' => 'monri',
            'payments.gateways.monri' => ['enabled' => true, 'authenticity_token' => 'test-token', 'merchant_key' => 'test-key'],
            'payments.urls.callback_base' => 'https://example.test/webhooks/payments',
        ]);
        app(SubscriptionService::class)->startTrial($practice['organization'], 'pro');
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');

        return $practice;
    }

    private function client(): PatientIdentity
    {
        $user = User::query()->create(['email' => 'polaznik-'.uniqid().'@example.test'])->refresh();

        return PatientIdentity::create(['user_id' => $user->id]);
    }

    /**
     * @param  Practice  $practice
     */
    private function join(array $practice, PatientIdentity $patient): Appointment
    {
        $appointment = app(PublicBookingService::class)->book($practice['location'], $practice['service']->refresh(), $this->tomorrowAt('10:00')->utc(), $practice['provider']->id, $patient);
        app(TenantContext::class)->set($practice['organization']->id);

        return $appointment;
    }

    private function attendeeOf(Appointment $session, PatientIdentity $patient): AppointmentAttendee
    {
        return AppointmentAttendee::query()->where('appointment_id', $session->id)->where('patient_identity_id', $patient->id)->firstOrFail();
    }

    private function depositOf(AppointmentAttendee $attendee): AppointmentDeposit
    {
        return AppointmentDeposit::query()->where('attendee_id', $attendee->id)->sole();
    }

    private function pay(Appointment $session, PatientIdentity $patient): void
    {
        $checkout = app(PublicBookingService::class)->depositCheckout($session, $patient, 'k@example.test');
        $this->assertNotNull($checkout);
        app(OnlinePaymentService::class)->settle(GatewayCallbackResult::approved('monri', $checkout->redirect->providerReference, (string) $checkout->amount, $checkout->currency));
        app(TenantContext::class)->set($session->organization_id);
    }

    public function test_joining_a_group_with_deposit_holds_a_seat_and_counts_toward_capacity(): void
    {
        $practice = $this->groupPractice(capacity: 2);
        $first = $this->client();
        $second = $this->client();

        $session = $this->join($practice, $first);

        $this->assertSame(AppointmentStatus::Confirmed, $session->status, 'sesija je potvrdjena, depozit je po polazniku');
        $attendee = $this->attendeeOf($session, $first);
        $this->assertSame(AppointmentAttendee::PENDING_DEPOSIT, $attendee->status);
        $deposit = $this->depositOf($attendee);
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('20.00', (string) $deposit->amount);
        $this->assertSame($session->id, $deposit->appointment_id);

        $this->join($practice, $second);
        $this->assertSame(2, app(GroupSessionService::class)->taken($session), 'drzano mjesto se racuna u popunjenost');

        // Popunjena sesija se javno vise ne nudi: pokusaj prijave daje "termin nije slobodan".
        $this->expectException(SlotNoLongerAvailableException::class);
        $this->join($practice, $this->client());
    }

    public function test_payment_confirms_the_seat_and_a_pending_seat_gets_no_reminder(): void
    {
        $practice = $this->groupPractice();
        $patient = $this->client();
        $session = $this->join($practice, $patient);

        $this->assertSame(0, $session->attendees()->where('status', AppointmentAttendee::BOOKED)->count(), 'dok depozit nije placen nema potvrdjenog polaznika (a time ni podsjetnika)');

        $this->pay($session, $patient);

        $attendee = $this->attendeeOf($session, $patient);
        $this->assertSame(AppointmentAttendee::BOOKED, $attendee->status);
        $this->assertSame(DepositStatus::Paid, $this->depositOf($attendee)->status);
        $this->assertSame(AppointmentStatus::Confirmed, $session->refresh()->status);
    }

    public function test_unpaid_deposit_expires_frees_the_seat_and_empty_session_is_cancelled(): void
    {
        $practice = $this->groupPractice(capacity: 3);
        $payer = $this->client();
        $ghost = $this->client();

        $session = $this->join($practice, $payer);
        $this->join($practice, $ghost);
        $this->pay($session, $payer);

        // Istek roka oslobadja samo mjesto koje nije placeno; sesija ostaje (ima placenog polaznika).
        $expired = app(DepositService::class)->expireDue(CarbonImmutable::now()->addHours(2));
        $this->assertSame(1, $expired);
        $this->assertSame(AppointmentAttendee::CANCELLED, $this->attendeeOf($session, $ghost)->status);
        $this->assertSame(AppointmentAttendee::BOOKED, $this->attendeeOf($session, $payer)->status);
        $this->assertSame(AppointmentStatus::Confirmed, $session->refresh()->status);
        $this->assertSame(DepositStatus::Expired, $this->depositOf($this->attendeeOf($session, $ghost))->status);

        // Sesija sa jedinim (nepacenim) polaznikom se otkazuje kad depozit istekne.
        $solo = $this->groupPractice();
        $only = $this->client();
        $soloSession = $this->join($solo, $only);
        app(DepositService::class)->expireDue(CarbonImmutable::now()->addHours(2));
        $this->assertSame(AppointmentStatus::Cancelled, $soloSession->refresh()->status);
    }

    public function test_releasing_the_deposit_frees_the_seat(): void
    {
        $practice = $this->groupPractice();
        $patient = $this->client();
        $other = $this->client();
        $session = $this->join($practice, $patient);
        $this->join($practice, $other);

        app(PublicBookingService::class)->releaseDeposit($session, $patient);

        $this->assertSame(AppointmentAttendee::CANCELLED, $this->attendeeOf($session, $patient)->status);
        $this->assertSame(AppointmentAttendee::PENDING_DEPOSIT, $this->attendeeOf($session, $other)->status);
        $this->assertSame(AppointmentStatus::Confirmed, $session->refresh()->status);
    }

    public function test_leaving_follows_the_location_cancellation_rule(): void
    {
        // Rano odustajanje (rok jos nije prosao): depozit se vraca.
        $practice = $this->groupPractice();
        $practice['location']->forceFill(['patient_cancel_notice_hours' => 1])->save();
        $early = $this->client();
        $session = $this->join($practice, $early);
        $this->pay($session, $early);
        $this->assertTrue(app(GroupSessionService::class)->leave($session, $early->id));
        $this->assertSame(DepositStatus::RefundPending, $this->depositOf($this->attendeeOf($session, $early))->status);

        // Kasno odustajanje (unutar roka): depozit ostaje biznisu.
        $late = $this->groupPractice();
        $late['location']->forceFill(['patient_cancel_notice_hours' => 72])->save();
        $lateClient = $this->client();
        $lateSession = $this->join($late, $lateClient);
        $this->pay($lateSession, $lateClient);
        $this->assertTrue(app(GroupSessionService::class)->leave($lateSession, $lateClient->id));
        $this->assertSame(DepositStatus::Forfeited, $this->depositOf($this->attendeeOf($lateSession, $lateClient))->status);
    }

    public function test_business_cancelling_the_session_refunds_every_paid_attendee(): void
    {
        $practice = $this->groupPractice(capacity: 3);
        $a = $this->client();
        $b = $this->client();
        $session = $this->join($practice, $a);
        $this->join($practice, $b);
        $this->pay($session, $a);
        $this->pay($session, $b);

        app(CancellationService::class)->cancel($session, 'staff', false);

        foreach ([$a, $b] as $patient) {
            $this->assertSame(DepositStatus::RefundPending, $this->depositOf($this->attendeeOf($session, $patient))->status);
        }
    }

    public function test_no_show_forfeits_only_that_attendees_deposit(): void
    {
        $practice = $this->groupPractice(capacity: 3);
        $absent = $this->client();
        $present = $this->client();
        $session = $this->join($practice, $absent);
        $this->join($practice, $present);
        $this->pay($session, $absent);
        $this->pay($session, $present);

        $this->assertTrue(app(GroupSessionService::class)->markNoShow($this->attendeeOf($session, $absent)->id));

        $this->assertSame(DepositStatus::Forfeited, $this->depositOf($this->attendeeOf($session, $absent))->status);
        $this->assertSame(DepositStatus::Paid, $this->depositOf($this->attendeeOf($session, $present))->status);
        $this->assertSame(AppointmentAttendee::NO_SHOW, $this->attendeeOf($session, $absent)->status);
    }

    public function test_public_payment_page_resolves_the_attendee_deposit_from_the_signed_link(): void
    {
        config(['payments.deposit_page_enabled' => true]);
        $practice = $this->groupPractice();
        $patient = $this->client();
        $session = $this->join($practice, $patient);
        $deposit = $this->depositOf($this->attendeeOf($session, $patient));
        app(TenantContext::class)->forget();

        $this->get(DepositPaymentController::linkFor($session, $deposit))
            ->assertOk()
            ->assertSee('20,00 KM')
            ->assertSee('authenticity_token', false);
    }
}
