<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Scheduling\PublicBookingService;
use App\Enums\AppointmentStatus;
use App\Livewire\Public\BookAppointment;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\PriceItem;
use App\Models\PublicProfile;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Javni tokovi bez tenant konteksta pod PRODUKCIJSKOM DB ulogom (bez SUPERUSER/BYPASSRLS), nakon sto `locations`, `services`, `price_items`,
 * `public_profiles`, radno vrijeme, jezici, zatvaranja, resursi, blokade i odsustva imaju RLS (migracija 000305): imenik, javni profil, widget, sitemap,
 * naslovna, javna dostupnost i javna rezervacija (gost). Seed ide kao vlasnik baze, tok kao ograniceni korisnik. Nije zamjena za provjeru na stagingu.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PublicFlowsRestrictedRoleTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;
    use RestrictedDatabaseRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRestrictedRole();
        RateLimiter::clear('public-booking|127.0.0.1');
    }

    /**
     * @return Practice
     */
    private function publicPractice(): array
    {
        $practice = $this->makeBookablePractice();
        $slug = 'rls-'.substr((string) $practice['location']->id, 0, 8);
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => $slug, 'city' => 'Sarajevo', 'country_code' => 'BA', 'widget_origins' => ['https://site.example']])->save();
        $practice['service']->forceFill(['public' => true])->save();
        PriceItem::create(['organization_id' => $practice['organization']->id, 'service_id' => $practice['service']->id, 'name' => 'Cijena', 'price_type' => 'fixed', 'amount_min' => '25.00', 'currency' => 'BAM', 'active' => true]);
        PublicProfile::create(['organization_id' => $practice['organization']->id, 'location_id' => $practice['location']->id, 'headline' => ['sr' => 'Naslov'], 'description' => ['sr' => 'Opis'], 'published' => true, 'verified_at' => now()]);
        app(TenantContext::class)->forget();
        Cache::flush();

        return $practice;
    }

    public function test_directory_profile_widget_sitemap_and_landing_work_under_restricted_role(): void
    {
        $practice = $this->publicPractice();
        $slug = (string) $practice['location']->public_slug;

        $this->asRestricted();
        $this->getJson('/public/practices?city=Sarajevo')->assertOk()->assertJsonFragment(['public_slug' => $slug]);

        $this->asRestricted();
        $this->getJson('/public/practices/'.$slug)->assertOk()->assertJsonPath('public_slug', $slug)->assertJsonPath('services.0.name', $practice['service']->name);

        $this->asRestricted();
        $this->getJson('/public/widget/'.$slug, ['Origin' => 'https://site.example'])->assertOk()->assertJsonPath('services.0.name', $practice['service']->name);

        $this->asRestricted();
        $this->get('/sitemap.xml')->assertOk()->assertSee($slug);

        $this->asRestricted();
        $this->get('/biznisi/'.$slug)->assertOk()->assertSee($practice['service']->name);

        $this->asRestricted();
        $this->get('/biznisi')->assertOk();

        $this->asRestricted();
        $this->get('/')->assertOk();
    }

    public function test_unlisted_location_and_non_public_service_stay_invisible_under_restricted_role(): void
    {
        $practice = $this->publicPractice();
        $slug = (string) $practice['location']->public_slug;
        $practice['location']->forceFill(['public_listed' => false])->save();
        app(TenantContext::class)->forget();

        $this->asRestricted();
        $this->getJson('/public/practices/'.$slug)->assertNotFound();

        $this->asRestricted();
        $this->getJson('/public/widget/'.$slug, ['Origin' => 'https://site.example'])->assertNotFound();

        $this->asRestricted();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee($slug);

        $this->asRestricted();
        $organizationId = $practice['organization']->id;
        $this->assertSame(0, DB::table('locations')->where('organization_id', $organizationId)->count(), 'neobjavljena lokacija se ne vidi bez konteksta');
        $this->assertSame(1, DB::table('services')->where('organization_id', $organizationId)->count(), 'javna usluga se vidi i bez konteksta');
        $this->assertSame(0, DB::table('provider_absences')->where('organization_id', $organizationId)->count());
    }

    public function test_guest_public_booking_works_under_restricted_role(): void
    {
        $practice = $this->publicPractice();
        $start = $this->tomorrowAt('10:00');
        $slug = (string) $practice['location']->public_slug;
        $key = $practice['provider']->id.'|'.$start->utc()->toIso8601String();

        $this->asRestricted();
        $guest = Livewire::test(BookAppointment::class, ['slug' => $slug])
            ->call('chooseService', $practice['service']->id)
            ->call('chooseDate', $start->toDateString())
            ->call('chooseSlot', $key);

        $this->asRestricted();
        $guest->set('name', 'Gost Restricted')->set('phone', '+387 61 000 111')->set('privacy', true)->call('submit');
        $guest->assertSet('error', null);

        $this->asOwner();
        $appointment = Appointment::withoutGlobalScopes()->where('organization_id', $practice['organization']->id)->where('source', PublicBookingService::SOURCE)->sole();
        $this->assertSame(AppointmentStatus::Requested, $appointment->status);
        $this->assertSame($practice['location']->id, Location::withoutTenantScope()->whereKey($appointment->location_id)->value('id'));
    }
}
