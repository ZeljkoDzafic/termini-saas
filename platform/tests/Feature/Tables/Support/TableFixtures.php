<?php

declare(strict_types=1);

namespace Tests\Feature\Tables\Support;

use App\Domain\Identity\CurrentUserContext;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\TableAdjacency;
use App\Models\TableSetting;
use App\Models\TableShift;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;

/**
 * Restoran za testove rezervacije stolova (spec 006): organizacija, vlasnik, lokacija sa ukljucenom rezervacijom, zona, smjene ručka (12-14:30) i
 * večere (18-21:30) svakog dana i pomocnici za stolove. Tenant kontekst ostaje postavljen na organizaciju.
 *
 * @phpstan-type Restaurant array{organization: Organization, user: User, location: Location, area: DiningArea}
 */
trait TableFixtures
{
    use PracticeSchedulingFixtures;

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $locationAttributes
     * @return Restaurant
     */
    protected function makeRestaurant(array $settings = [], array $locationAttributes = [], bool $withShifts = true): array
    {
        $organization = $this->makeOrganization(['public_name' => 'Kafana Test']);
        $user = $this->makeMember($organization, Role::OwnerAdmin);
        app(TenantContext::class)->set($organization->id);

        $location = $this->makeLocation($organization, [
            'name' => 'Kafana Test',
            'street' => 'Ferhadija 1',
            'city' => 'Sarajevo',
            'public_listed' => true,
            'public_slug' => 'kafana-'.Str::lower(Str::random(8)),
            'table_booking_enabled' => true,
            ...$locationAttributes,
        ]);

        TableSetting::create(['location_id' => $location->id, 'organization_id' => $organization->id, ...$settings]);
        $area = DiningArea::create(['organization_id' => $organization->id, 'location_id' => $location->id, 'name' => 'Sala', 'position' => 1]);

        if ($withShifts) {
            for ($weekday = 1; $weekday <= 7; $weekday++) {
                foreach ([['Rucak', '12:00:00', '14:30:00', '16:00:00'], ['Vecera', '18:00:00', '21:30:00', '23:00:00']] as [$name, $starts, $last, $ends]) {
                    TableShift::create(['organization_id' => $organization->id, 'location_id' => $location->id, 'weekday' => $weekday, 'name' => $name, 'starts_at' => $starts, 'last_seating_at' => $last, 'ends_at' => $ends]);
                }
            }
        }

        return compact('organization', 'user', 'location', 'area');
    }

    /**
     * @param  Restaurant  $restaurant
     */
    protected function makeTable(array $restaurant, string $label, int $min, int $max, ?DiningArea $area = null, bool $combinable = true): DiningTable
    {
        $resource = Resource::create([
            'organization_id' => $restaurant['organization']->id,
            'location_id' => $restaurant['location']->id,
            'resource_type' => 'table',
            'name' => $label,
            'capabilities' => ['table'],
        ]);

        return DiningTable::create([
            'organization_id' => $restaurant['organization']->id,
            'location_id' => $restaurant['location']->id,
            'area_id' => ($area ?? $restaurant['area'])->id,
            'resource_id' => $resource->id,
            'label' => $label,
            'capacity_min' => $min,
            'capacity_max' => $max,
            'combinable' => $combinable,
        ]);
    }

    protected function adjacent(DiningTable $a, DiningTable $b): void
    {
        [$x, $y] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        TableAdjacency::create(['organization_id' => $a->organization_id, 'table_id' => $x, 'adjacent_table_id' => $y]);
    }

    /**
     * @param  Restaurant  $restaurant
     */
    protected function actAsRestaurant(array $restaurant): void
    {
        $this->actingAs($restaurant['user']);
        app(TenantContext::class)->set($restaurant['organization']->id);
        app(CurrentUserContext::class)->set($restaurant['user']->id);
    }

    /** Datum za koji lokalni dan sigurno nije prosao ni unutar najave (lokalni, Y-m-d). */
    protected function futureDate(int $days = 5): string
    {
        return CarbonImmutable::now('Europe/Sarajevo')->addDays($days)->toDateString();
    }

    protected function at(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($date.' '.$time, 'Europe/Sarajevo')->utc();
    }
}
