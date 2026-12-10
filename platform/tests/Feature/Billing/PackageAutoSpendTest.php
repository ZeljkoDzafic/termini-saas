<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Billing\Packages\PackageService;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\NoShowService;
use App\Enums\InvoiceStatus;
use App\Models\Appointment;
use App\Models\ClientPackage;
use App\Models\Invoice;
use App\Models\PackageRedemption;
use App\Models\ServicePackage;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 004 X19: termin se automatski rezervise iz paketa pri zakazivanju, vraca pri otkazivanju,
 * a racun termina se zatvara bez drugog umanjenja.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PackageAutoSpendTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
    }

    /**
     * @return array{0: Practice, 1: ClientPackage, 2: string}
     */
    private function scenario(): array
    {
        $practice = $this->makeBookablePractice();
        app(SubscriptionService::class)->startTrial($practice['organization'], 'pro');
        app(TenantContext::class)->set($practice['organization']->id);
        $patient = $this->makePatient($practice['organization'], 'Klijent '.uniqid());

        $offer = ServicePackage::create([
            'organization_id' => $practice['organization']->id, 'service_id' => $practice['service']->id, 'name' => 'Paket 3',
            'sessions' => 3, 'price' => '90', 'currency' => 'BAM', 'validity_days' => 365, 'active' => true,
        ]);
        $package = app(PackageService::class)->sell($offer, $patient->id);

        return [$practice, $package, $patient->id];
    }

    /**
     * @param  Practice  $practice
     */
    private function book(array $practice, ?string $patientId, int $hour = 10): Appointment
    {
        $start = CarbonImmutable::now('Europe/Sarajevo')->addDays(2)->setTime($hour, 0);

        return app(BookingService::class)->confirm($practice['service'], $practice['location'], $practice['engagement'], $start, $start->addMinutes(30), $patientId);
    }

    public function test_booking_reserves_a_session_and_cancelling_returns_it(): void
    {
        [$practice, $package, $patientId] = $this->scenario();

        $appointment = $this->book($practice, $patientId);

        $this->assertSame($package->id, $appointment->refresh()->client_package_id);
        $this->assertSame(2, $package->refresh()->sessions_remaining);
        $this->assertSame('reserve', PackageRedemption::query()->where('appointment_id', $appointment->id)->sole()->type);

        app(CancellationService::class)->cancel($appointment->refresh(), offerToWaitlist: false);

        $this->assertSame(3, $package->refresh()->sessions_remaining);
        $this->assertNull($appointment->refresh()->client_package_id);
        $this->assertSame(['reserve', 'release'], PackageRedemption::query()->where('appointment_id', $appointment->id)->orderBy('created_at')->orderBy('type', 'desc')->pluck('type')->all());

        // Dvostruko otkazivanje ne vraca dvaput.
        app(CancellationService::class)->cancel($appointment->refresh(), offerToWaitlist: false);
        $this->assertSame(3, $package->refresh()->sessions_remaining);
    }

    public function test_no_show_keeps_the_session_consumed_and_invoice_settles_without_double_spend(): void
    {
        [$practice, $package, $patientId] = $this->scenario();
        $appointment = $this->book($practice, $patientId);

        $invoice = Invoice::create([
            'organization_id' => $practice['organization']->id, 'patient_identity_id' => $patientId, 'appointment_id' => $appointment->id,
            'status' => InvoiceStatus::Issued, 'total_amount' => '30.00', 'currency' => 'BAM', 'issued_at' => CarbonImmutable::now(),
        ]);
        $result = app(PackageService::class)->redeem($package->refresh(), $invoice);

        $this->assertTrue($result['paid_in_full']);
        $this->assertSame(2, $package->refresh()->sessions_remaining, 'rezervisan termin se ne umanjuje drugi put');
        $this->assertSame('settle', PackageRedemption::query()->where('invoice_id', $invoice->id)->sole()->type);

        app(NoShowService::class)->markNoShow($appointment->refresh());
        $this->assertSame(2, $package->refresh()->sessions_remaining, 'no-show ne vraca termin');
    }

    public function test_no_matching_package_or_plan_without_feature_leaves_booking_untouched(): void
    {
        [$practice, $package, $patientId] = $this->scenario();
        config(['plans.plans.pro.features' => []]);
        $appointment = $this->book($practice, $patientId);

        $this->assertNull($appointment->refresh()->client_package_id);
        $this->assertSame(3, $package->refresh()->sessions_remaining);

        $walkIn = $this->book($practice, null, 12);
        $this->assertNull($walkIn->refresh()->client_package_id);
    }

    public function test_exhausted_package_is_not_used_and_packages_are_per_client(): void
    {
        [$practice, $package, $patientId] = $this->scenario();
        $other = $this->makePatient($practice['organization'], 'Drugi '.uniqid());

        $this->assertNull($this->book($practice, $other->id, 9)->client_package_id);

        $this->book($practice, $patientId, 10);
        $this->book($practice, $patientId, 11);
        $this->book($practice, $patientId, 12);
        $this->assertSame(0, $package->refresh()->sessions_remaining);
        $fourth = $this->book($practice, $patientId, 13);
        $this->assertNull($fourth->refresh()->client_package_id);
    }
}
