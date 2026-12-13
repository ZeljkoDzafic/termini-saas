<?php

declare(strict_types=1);

namespace Tests\Feature\Marketplace;

use App\Domain\Marketplace\SlotDiscoveryService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Javna dostupnost (`/public/slots`, widget, javno zakazivanje) je anonimna: nema HTTP tenant middleware-a. Pod produkcijskom
 * DB ulogom (RLS FORCE) engine bez PostgreSQL konteksta biznisa ne vidi tudje, pa ni VLASTITE termine biznisa, i nudio bi
 * zauzeto vrijeme kao slobodno. Test dokazuje da zauzet termin nije ponudjen ni pod ogranicenom ulogom.
 */
final class PublicSlotsRestrictedRoleTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;
    use RestrictedDatabaseRole;

    public function test_booked_slot_is_not_offered_publicly_under_the_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 60])->save();
        $practice['service']->forceFill(['public' => true])->save();
        $start = $this->tomorrowAt('10:00');
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Zauzet Klijent'), $start);

        $key = $this->startKeys(...);
        $window = [$start->subHours(2)->utc(), $start->addHours(4)->utc()];

        app(TenantContext::class)->forget();
        $this->asOwner();
        $asOwner = $key(app(SlotDiscoveryService::class)->publicFreeSlots($practice['location'], $practice['service'], ...$window));
        $this->assertNotEmpty($asOwner);
        $this->assertNotContains($start->utc()->toIso8601String(), $asOwner);

        app(TenantContext::class)->forget();
        $this->asRestricted();
        $restricted = $key(app(SlotDiscoveryService::class)->publicFreeSlots($practice['location'], $practice['service'], ...$window));

        $this->assertNotEmpty($restricted, 'radno vrijeme i angazman se moraju vidjeti i pod ogranicenom ulogom');
        $this->assertNotContains($start->utc()->toIso8601String(), $restricted, 'zauzet termin se ne smije nuditi kao slobodan');
        $this->assertSame($asOwner, $restricted);
    }

    /**
     * @param  array<int, array{starts_at: string}>  $slots
     * @return list<string>
     */
    private function startKeys(array $slots): array
    {
        return array_values(array_map(static fn (array $s): string => CarbonImmutable::parse($s['starts_at'])->utc()->toIso8601String(), $slots));
    }
}
