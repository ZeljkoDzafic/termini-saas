<?php

declare(strict_types=1);

namespace Tests\Feature\Availability\Support;

use App\Models\EngagementSchedule;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Resource;
use App\Models\Service;
use App\Support\Database\Values\DateRange;
use Illuminate\Support\Str;

/**
 * Zajednicka fabrika minimalnog "bukabilnog" scenarija (organizacija + lokacija + radno vrijeme +
 * stomatolog + angazman + raspored + stolica + usluga) za Availability/Scheduling/Emergency
 * feature testove — izbjegava duplirani boilerplate u svakom test fajlu. Isti obrazac kao
 * tests/Feature/Authorization/Support/TenantOwnedRowFactory, ali orijentisano na booking domen
 * (gdje su medjusobne zavisnosti izmedju modela bitnije od "jedan red po modelu").
 */
trait BookingFixtures
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeOrganization(array $attributes = []): Organization
    {
        return Organization::create([
            'legal_name' => 'Test ordinacija d.o.o. '.Str::random(6),
            'public_name' => 'Test ordinacija',
            'country_code' => 'BA',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeLocation(Organization $organization, array $attributes = []): Location
    {
        return Location::create([
            'organization_id' => $organization->id,
            'name' => 'Test lokacija',
            'timezone' => 'Europe/Sarajevo',
            'country_code' => 'BA',
            'emergency_capable' => false,
            'public_listed' => false,
            'geocode_status' => 'pending',
            ...$attributes,
        ]);
    }

    protected function makeOpeningHours(
        Location $location,
        int $weekday,
        string $opensAt,
        string $closesAt,
        ?DateRange $effectiveRange = null,
    ): LocationOpeningHour {
        return LocationOpeningHour::create([
            'organization_id' => $location->organization_id,
            'location_id' => $location->id,
            'weekday' => $weekday,
            'opens_at' => $opensAt,
            'closes_at' => $closesAt,
            'effective_range' => $effectiveRange ?? new DateRange(null, null),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeProvider(array $attributes = []): Provider
    {
        return Provider::create([
            'display_name' => 'Dr. Test '.Str::random(6),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeEngagement(Provider $provider, Organization $organization, Location $location, array $attributes = []): ProviderEngagement
    {
        return ProviderEngagement::create([
            'provider_id' => $provider->id,
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'relationship_type' => 'employed',
            'starts_on' => now()->subYear()->toDateString(),
            'booking_enabled' => true,
            'accepting_new_patients' => true,
            ...$attributes,
        ]);
    }

    protected function makeEngagementSchedule(
        ProviderEngagement $engagement,
        Location $location,
        int $weekday,
        string $startsAt,
        string $endsAt,
        ?DateRange $effectiveRange = null,
    ): EngagementSchedule {
        return EngagementSchedule::create([
            'organization_id' => $engagement->organization_id,
            'engagement_id' => $engagement->id,
            'location_id' => $location->id,
            'weekday' => $weekday,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'effective_range' => $effectiveRange ?? new DateRange(null, null),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeChair(Organization $organization, Location $location, array $attributes = []): Resource
    {
        return Resource::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'resource_type' => 'chair',
            'name' => 'Stolica '.Str::random(4),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeService(Organization $organization, array $attributes = []): Service
    {
        return Service::create([
            'organization_id' => $organization->id,
            'name' => 'Pregled',
            'category' => 'general',
            'duration_min' => 30,
            'buffer_before_min' => 0,
            'buffer_after_min' => 0,
            'booking_mode' => 'direct',
            'required_capabilities' => [],
            'emergency_reserve_slots_per_day' => 0,
            ...$attributes,
        ]);
    }
}
