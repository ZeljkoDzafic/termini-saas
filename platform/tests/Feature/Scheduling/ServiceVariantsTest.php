<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\EffectiveService;
use App\Domain\Scheduling\PublicBookingService;
use App\Enums\BookingMode;
use App\Livewire\Public\BookAppointment;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\ServiceVariant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * ADR T-0001 korak 1 (spec 003 D02): varijante usluge. Trajanje varijante ide kroz isti engine/booking kao uslugu,
 * termin pamti varijantu, javni tok trazi izbor varijante, a tuđi biznis ne vidi varijante (RLS).
 */
final class ServiceVariantsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;
    use RestrictedDatabaseRole;

    public function test_variant_duration_drives_slots_booking_and_is_recorded(): void
    {
        $practice = $this->makeBookablePractice();
        $short = ServiceVariant::create(['organization_id' => $practice['organization']->id, 'service_id' => $practice['service']->id, 'name' => 'Kratko', 'duration_min' => 30, 'position' => 1]);
        $long = ServiceVariant::create(['organization_id' => $practice['organization']->id, 'service_id' => $practice['service']->id, 'name' => 'Dugo', 'duration_min' => 90, 'position' => 2]);
        $start = $this->tomorrowAt('10:00');
        $engine = app(AvailabilityEngine::class);

        $longService = EffectiveService::of($practice['service'], $long);
        $slots = $engine->findSlots($longService, $practice['location'], $start->subHours(2), $start->addHours(6));
        $this->assertNotEmpty($slots);
        $this->assertSame(90, (int) $slots[0]->start->diffInMinutes($slots[0]->end));

        $appointment = app(BookingService::class)->confirm($longService, $practice['location'], $practice['engagement'], $start, $start->addMinutes(90), PatientIdentity::create([])->id);
        $this->assertSame($long->id, $appointment->service_variant_id);
        $this->assertSame($practice['service']->id, $appointment->service_id);
        $this->assertSame(30, $practice['service']->fresh()?->duration_min, 'usluga nije izmijenjena kopijom');

    }

    public function test_variant_must_belong_to_service_and_be_active(): void
    {
        $practice = $this->makeBookablePractice();
        $other = $this->makeService($practice['organization'], ['name' => 'Druga', 'duration_min' => 20]);
        $foreign = ServiceVariant::create(['organization_id' => $practice['organization']->id, 'service_id' => $other->id, 'name' => 'X', 'duration_min' => 10]);
        $inactive = ServiceVariant::create(['organization_id' => $practice['organization']->id, 'service_id' => $practice['service']->id, 'name' => 'Y', 'duration_min' => 10, 'active' => false]);

        foreach ([$foreign, $inactive] as $variant) {
            try {
                EffectiveService::of($practice['service'], $variant);
                $this->fail('varijanta mora pripadati usluzi i biti aktivna');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_public_flow_requires_variant_and_books_with_its_duration(): void
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'var-'.substr((string) $practice['location']->id, 0, 8)])->save();
        $practice['service']->forceFill(['public' => true, 'booking_mode' => BookingMode::Direct->value])->save();
        $long = ServiceVariant::create(['organization_id' => $practice['organization']->id, 'service_id' => $practice['service']->id, 'name' => 'Dugo', 'duration_min' => 60]);
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');
        $start = $this->tomorrowAt('10:00');
        $user = $this->makeMember($practice['organization'], \App\Support\Authorization\Role::OwnerAdmin);
        PatientIdentity::create(['user_id' => $user->id]);

        $this->assertNull(PublicBookingService::publicEffectiveService($practice['location'], $practice['service']->id, null), 'usluga sa varijantama trazi izbor');
        $this->assertSame(60, PublicBookingService::publicEffectiveService($practice['location'], $practice['service']->id, $long->id)?->duration_min);

        Livewire::actingAs($user)->test(BookAppointment::class, ['slug' => $practice['location']->public_slug])
            ->call('chooseService', $practice['service']->id)
            ->assertSee('Dugo')
            ->call('chooseVariant', $long->id)
            ->call('chooseDate', $start->toDateString())
            ->call('chooseSlot', $practice['provider']->id.'|'.$start->utc()->toIso8601String())
            ->call('submit')
            ->assertSet('error', null);

        app(TenantContext::class)->set($practice['organization']->id);
        $appointment = Appointment::query()->where('source', PublicBookingService::SOURCE)->sole();
        $this->assertSame($long->id, $appointment->service_variant_id);
        $this->assertSame(60, (int) $appointment->slot->start?->diffInMinutes($appointment->slot->end));
    }

    public function test_variants_are_tenant_scoped_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $a = $this->makeBookablePractice();
        $b = $this->makeBookablePractice();
        ServiceVariant::create(['organization_id' => $a['organization']->id, 'service_id' => $a['service']->id, 'name' => 'A', 'duration_min' => 10]);
        ServiceVariant::create(['organization_id' => $b['organization']->id, 'service_id' => $b['service']->id, 'name' => 'B', 'duration_min' => 10]);
        app(TenantContext::class)->forget();

        $this->asRestricted();
        $this->assertCount(0, \Illuminate\Support\Facades\DB::table('service_variants')->get(), 'bez konteksta nista');

        $names = \App\Support\Tenancy\RunsInTenant::run($a['organization']->id, static fn (): array => ServiceVariant::query()->pluck('name')->all());
        $this->assertSame(['A'], $names);
        $this->assertSame(1, PublicBookingService::publicVariants($b['location'], $b['service'])->count());
        $this->assertInstanceOf(Organization::class, $a['organization']);
    }
}
