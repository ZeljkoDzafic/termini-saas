<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableReservationService;
use App\Domain\Tenancy\TenantResolver;
use App\Enums\PlanLimit;
use App\Mail\TableReservationMail;
use App\Models\TableReservation;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Tables\Support\TableFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Sistemske pretrage bez tenant konteksta (TV ekran cekaonice, rjesavanje poddomene, popis lokacija za podsjetnike stolova, broj lokacija za plan) pod PRODUKCIJSKOM DB
 * ulogom, i za NEOBJAVLJENU lokaciju: RLS na `locations` bez konteksta vidi samo objavljene, pa ovi tokovi moraju u sistemski ili tenant kontekst.
 */
final class SystemLookupsRestrictedRoleTest extends TestCase
{
    use DatabaseTransactions;
    use RestrictedDatabaseRole;
    use TableFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->prepareRestrictedRole();
    }

    public function test_waiting_room_screen_and_subdomain_resolve_for_an_unlisted_location_under_restricted_role(): void
    {
        $r = $this->makeRestaurant();
        $location = $r['location'];
        $location->forceFill(['public_listed' => false, 'public_slug' => 'skriveno-'.substr((string) $location->id, 0, 8)])->save();
        $slug = (string) $location->public_slug;
        $url = URL::signedRoute('waiting-room.screen', ['location' => $location->id]);
        app(TenantContext::class)->forget();

        $this->asRestricted();
        $this->get($url)->assertOk();

        $this->asRestricted();
        $resolved = app(TenantResolver::class)->resolve(Request::create('https://'.$slug.'.nadjitermin.test/'));
        $this->assertSame($r['organization']->id, $resolved);
    }

    public function test_location_usage_counts_unlisted_locations_without_context_under_restricted_role(): void
    {
        $r = $this->makeRestaurant();
        $r['location']->forceFill(['public_listed' => false])->save();
        $organizationId = $r['organization']->id;
        app(TenantContext::class)->forget();

        $this->asRestricted();
        $this->assertSame(1, app(EntitlementService::class)->usage($organizationId, PlanLimit::Locations));
    }

    public function test_table_reminders_include_unlisted_restaurants_under_restricted_role(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $r['location']->forceFill(['public_listed' => false])->save();
        $booking = app(TableReservationService::class)->book($r['location'], $this->at($this->futureDate(1), '18:00'), 2, new GuestContact('Amra Test', '+38761111222', 'amra@example.test', 'sr'));
        TableReservation::query()->whereKey($booking->appointment->id)->update(['confirmation_sent_at' => now()->subHours(3)]);
        $this->travelTo(CarbonImmutable::parse($booking->slot->start)->subHours(10));
        app(TenantContext::class)->forget();
        DB::statement('SELECT 1');

        $this->asRestricted();
        $this->artisanCommand('tables:send-reminders')->assertSuccessful();

        Mail::assertSent(TableReservationMail::class, fn (TableReservationMail $m): bool => $m->kind === 'reminder');
    }
}
