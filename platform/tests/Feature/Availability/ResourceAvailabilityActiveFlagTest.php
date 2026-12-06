<?php

declare(strict_types=1);

namespace Tests\Feature\Availability;

use App\Domain\Availability\ResourceAvailabilityResolver;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * tasks.md T101 acceptance: deaktiviran resurs (Resource::active = false) mora nestati iz
 * ResourceAvailabilityResolver-a, bez obzira odakle je deaktiviran (Filament UI ili direktno
 * preko modela) — Ustav §5, termin se ne potvrdjuje bez stvarno dostupnog obaveznog resursa.
 */
final class ResourceAvailabilityActiveFlagTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_inactive_resource_has_no_available_intervals(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);

        app(TenantContext::class)->set($organization->id);

        $chair = $this->makeChair($organization, $location, ['active' => true]);

        $start = CarbonImmutable::parse('2026-08-03 08:00:00', 'UTC');
        $end = $start->addHours(8);

        $resolver = new ResourceAvailabilityResolver;

        $whileActive = $resolver->resourceIntervalSet($chair, $start, $end);
        $this->assertFalse($whileActive->isEmpty(), 'Aktivan resurs bez blokada mora biti dostupan.');

        $chair->update(['active' => false]);
        $chair->refresh();

        $whileInactive = $resolver->resourceIntervalSet($chair, $start, $end);
        $this->assertTrue($whileInactive->isEmpty(), 'Deaktiviran resurs ne smije nuditi nijedan slobodan interval.');
    }

    public function test_inactive_resource_is_excluded_from_capability_match_at_location_level(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);

        app(TenantContext::class)->set($organization->id);

        $chair = $this->makeChair($organization, $location, ['active' => true]);

        $start = CarbonImmutable::parse('2026-08-03 08:00:00', 'UTC');
        $end = $start->addHours(8);

        $resolver = new ResourceAvailabilityResolver;

        $whileActive = $resolver->anyAvailableForCapability($location, 'chair', $start, $end);
        $this->assertFalse($whileActive->isEmpty(), 'Lokacija sa aktivnom stolicom mora imati dostupnost za capability "chair".');

        $chair->update(['active' => false]);

        $whileInactive = $resolver->anyAvailableForCapability($location, 'chair', $start, $end);
        $this->assertTrue($whileInactive->isEmpty(), 'Deaktivirana stolica se ne smije racunati u dostupnost lokacije.');
    }
}
