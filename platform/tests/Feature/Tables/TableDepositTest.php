<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableAvailability;
use App\Domain\Tables\TableReservationService;
use App\Enums\AppointmentStatus;
use App\Enums\DepositStatus;
use App\Models\AppointmentDeposit;
use App\Models\AppointmentResource;
use App\Models\DiningArea;
use App\Models\Location;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Tables\Support\TableFixtures;
use Tests\TestCase;

/**
 * Spec 006: depozit po osobi za velika drustva (iza flaga) preko postojeceg mehanizma depozita; bez provajdera ili plana depozit se ne trazi.
 */
final class TableDepositTest extends TestCase
{
    use DatabaseTransactions;
    use TableFixtures;

    /**
     * @return array{organization: Organization, user: User, location: Location, area: DiningArea}
     */
    private function restaurant(bool $gateway = true): array
    {
        $r = $this->makeRestaurant(['deposit_enabled' => true, 'deposit_per_person' => '5.00', 'deposit_min_party' => 6]);
        $this->makeTable($r, 'Veliki', 6, 10);

        if (! $gateway) {
            config(['payments.gateways.monri.enabled' => false]);
        }

        if ($gateway) {
            config([
                'payments.default' => 'monri',
                'payments.gateways.monri' => ['enabled' => true, 'authenticity_token' => 'test-token', 'merchant_key' => 'test-key'],
                'payments.urls.callback_base' => 'https://example.test/webhooks/payments',
            ]);
        }

        app(SubscriptionService::class)->startTrial($r['organization'], 'pro');

        return $r;
    }

    public function test_large_party_holds_table_with_deposit_and_expiry_releases_it(): void
    {
        $r = $this->restaurant();
        $date = $this->futureDate();
        $booking = app(TableReservationService::class)->book($r['location'], $this->at($date, '18:00'), 8, new GuestContact('Velika Grupa', '+38761111222', 'g@example.test'));

        $this->assertSame(AppointmentStatus::Held, $booking->appointment->status);
        $this->assertTrue($booking->awaitsDeposit());
        $this->assertSame('40.00', (string) $booking->deposit?->amount);
        $this->assertSame(1, AppointmentResource::query()->where('appointment_id', $booking->appointment->id)->where('active', true)->count(), 'sto je zadrzan');

        AppointmentDeposit::query()->whereKey($booking->deposit?->id)->update(['expires_at' => now()->subMinute()]);
        $this->assertSame(1, app(DepositService::class)->expireDue());
        $this->assertSame(AppointmentStatus::Cancelled, $booking->appointment->refresh()->status);
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $booking->appointment->id)->where('active', true)->count());
        $this->assertNotEmpty(app(TableAvailability::class)->slots($r['location'], $date, 8));
    }

    public function test_paid_deposit_is_forfeited_on_no_show(): void
    {
        $r = $this->restaurant();
        $booking = app(TableReservationService::class)->book($r['location'], $this->at($this->futureDate(), '18:00'), 8, new GuestContact('Velika Grupa', '+38761111222'));
        $deposit = $booking->deposit;
        $this->assertNotNull($deposit);
        $deposit->forceFill(['status' => DepositStatus::Paid])->save();
        $booking->appointment->forceFill(['status' => AppointmentStatus::Confirmed])->save();

        app(TableReservationService::class)->noShow($booking->appointment->refresh());

        $this->assertSame(DepositStatus::Forfeited, $deposit->refresh()->status);
    }

    public function test_small_party_and_missing_gateway_need_no_deposit(): void
    {
        $r = $this->restaurant();
        $this->makeTable($r, 'Mali', 1, 4);
        $small = app(TableReservationService::class)->book($r['location'], $this->at($this->futureDate(), '12:00'), 4, new GuestContact('Mala Grupa', '+38761111222'), 'online');
        $this->assertFalse($small->awaitsDeposit());
        $this->assertSame(AppointmentStatus::Confirmed, $small->appointment->status);

        $r2 = $this->restaurant(gateway: false);
        $big = app(TableReservationService::class)->book($r2['location'], $this->at($this->futureDate(), '18:00'), 8, new GuestContact('Velika Grupa', '+38761111222'));
        $this->assertFalse($big->awaitsDeposit());
        $this->assertSame(AppointmentStatus::Confirmed, $big->appointment->status);
    }
}
