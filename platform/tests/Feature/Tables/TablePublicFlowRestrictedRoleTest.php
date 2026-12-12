<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableReservationLinks;
use App\Domain\Tables\TableReservationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Tables\Support\TableFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Spec 006 O03: javni tokovi rezervacije stola pod PRODUKCIJSKOM DB ulogom (bez SUPERUSER/BYPASSRLS): ponuda termina, rezervacija (sa spajanjem gosta),
 * lista cekanja i link gosta. Seed ide kao vlasnik baze, tok kao ograniceni korisnik (isti obrazac kao NewFlowsRestrictedRoleTest). Nije zamjena za provjeru na stagingu.
 */
final class TablePublicFlowRestrictedRoleTest extends TestCase
{
    use DatabaseTransactions;
    use RestrictedDatabaseRole;
    use TableFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('table-booking|127.0.0.1');
        RateLimiter::clear('table-waitlist|127.0.0.1');
        $this->prepareRestrictedRole();
    }

    public function test_public_availability_reservation_and_guest_link_work_under_restricted_role(): void
    {
        $r = $this->makeRestaurant(['guest_matching_enabled' => true]);
        $this->makeTable($r, 'S1', 1, 4);
        $slug = $r['location']->public_slug;
        $date = $this->futureDate();
        $organizationId = $r['organization']->id;
        app(TenantContext::class)->forget();

        $this->asRestricted();
        /** @var array{slots: list<array{starts_at: string}>} $json */
        $json = $this->getJson("/public/tables/{$slug}/availability?date={$date}&party_size=2")->assertOk()->json();
        $this->assertNotEmpty($json['slots']);

        $this->asRestricted();
        /** @var array{status: string} $res */
        $res = $this->postJson("/public/tables/{$slug}/reservations", [
            'starts_at' => $json['slots'][0]['starts_at'], 'party_size' => 2, 'name' => 'Amra Test', 'phone' => '+387 61 111 222', 'email' => 'amra@example.test', 'link_history' => true,
        ])->assertCreated()->json();
        $this->assertSame('confirmed', $res['status']);

        $this->asRestricted();
        $this->postJson("/public/tables/{$slug}/reservations", ['starts_at' => $json['slots'][0]['starts_at'], 'party_size' => 2, 'name' => 'Drugi Gost', 'phone' => '+387 61 111 333'])->assertStatus(409);

        $this->asOwner();
        $this->assertSame(1, DB::table('table_reservations')->where('organization_id', $organizationId)->count());
        $this->assertSame(2, DB::table('table_guest_keys')->where('organization_id', $organizationId)->count(), 'telefon i e-mail kao slijepi indeks');
    }

    public function test_waitlist_and_manage_link_work_under_restricted_role(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $slug = $r['location']->public_slug;
        $date = $this->futureDate();
        $booking = app(TableReservationService::class)->book($r['location'], $this->at($date, '18:00'), 2, new GuestContact('Amra Test', '+38761111222', null, 'sr'));
        $url = TableReservationLinks::manageUrl($booking->appointment);
        $this->assertNotNull($url);
        app(TenantContext::class)->forget();

        $this->asRestricted();
        $this->postJson("/public/tables/{$slug}/waitlist", ['date' => $date, 'party_size' => 2, 'from_time' => '18:00', 'to_time' => '20:00', 'name' => 'Cekalac', 'phone' => '+387 61 222 333'])->assertSuccessful();

        $this->asRestricted();
        $this->get($url)->assertOk();

        $this->asOwner();
        $this->assertSame(1, DB::table('table_waitlist_entries')->where('organization_id', $r['organization']->id)->count());
    }
}
