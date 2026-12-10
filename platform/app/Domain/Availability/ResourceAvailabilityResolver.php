<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\AppointmentResource;
use App\Models\Location;
use App\Models\Resource;
use App\Models\ResourceBlock;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Dostupnost stolica/soba/opreme: resurs je pozitivno dostupan cijelo vrijeme dok je `active`,
 * minus `resource_blocks` i minus vec zauzeti termini (`appointment_resources`, active=true).
 * Ustav §5: termin se ne potvrdjuje ako obavezan resurs (stolica, oprema) nije dostupan.
 */
final class ResourceAvailabilityResolver
{
    public function resourceIntervalSet(Resource $resource, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): IntervalSet
    {
        if (! $resource->active) {
            return IntervalSet::empty();
        }

        $window = IntervalSet::of(new TimeRange($rangeStart, $rangeEnd));
        $negative = $this->negativeIntervalSet($resource, $rangeStart, $rangeEnd);

        return $window->subtract($negative);
    }

    /**
     * Unija dostupnosti svih aktivnih resursa na lokaciji koji zadovoljavaju $capability —
     * koristi se za "da li postoji BAR JEDAN slobodan resurs ovog tipa/sposobnosti" upit
     * (AvailabilityEngine korak 4). 'chair' se poredi sa resource_type, sve ostalo sa
     * `capabilities` jsonb nizom svakog resursa.
     */
    public function anyAvailableForCapability(
        Location $location,
        string $capability,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
    ): IntervalSet {
        $resources = $this->matchingResources($location, $capability);

        $union = IntervalSet::empty();

        foreach ($resources as $resource) {
            $union = $union->union($this->resourceIntervalSet($resource, $rangeStart, $rangeEnd));
        }

        return $union;
    }

    /**
     * Vrijeme u kojem je slobodno BAR $quantity RAZLICITIH resursa sposobnosti $capability (ADR T-0001 korak 2).
     * Za $quantity = 1 je isto sto i anyAvailableForCapability(). Racun je "pokrivenost u najmanje k skupova":
     * C_k' = C_k unija (C_{k-1} presjek S) za svaki skup slobodnog vremena S jednog resursa, sa C_0 = cijeli prozor,
     * pa engine ne nudi slot u kojem je slobodan samo jedan od dva potrebna resursa.
     */
    public function atLeastAvailableForCapability(
        Location $location,
        string $capability,
        int $quantity,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
    ): IntervalSet {
        if ($quantity <= 1) {
            return $this->anyAvailableForCapability($location, $capability, $rangeStart, $rangeEnd);
        }

        $resources = $this->matchingResources($location, $capability);

        if ($resources->count() < $quantity) {
            return IntervalSet::empty();
        }

        // $covered[k] = vrijeme u kojem je slobodno bar k resursa (k = 1..quantity).
        $covered = array_fill(1, $quantity, IntervalSet::empty());

        foreach ($resources as $resource) {
            $free = $this->resourceIntervalSet($resource, $rangeStart, $rangeEnd);

            for ($k = $quantity; $k >= 2; $k--) {
                $covered[$k] = $covered[$k]->union($covered[$k - 1]->intersect($free));
            }

            $covered[1] = $covered[1]->union($free);
        }

        return $covered[$quantity];
    }

    /**
     * Konkretni slobodni resursi (za stvarnu rezervaciju u BookingService::confirm()) koji
     * pokrivaju tacno $window — koristi se u koraku 7 (ponovna provjera unutar transakcije).
     *
     * @return Collection<int, resource>
     */
    public function availableResourcesFor(Location $location, string $capability, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return $this->matchingResources($location, $capability)
            ->filter(fn (Resource $resource): bool => $this->covers($resource, $start, $end))
            ->values();
    }

    /**
     * Da li je $resource slobodan tokom CIJELOG [$start, $end) (ne samo djelimicno). Poredjenje
     * ukupnog trajanja presjeka sa trajanjem prozora je ispravno bas zato sto je prozor jedan
     * jedinstven (kontinuiran) interval: ako bi negdje unutra postojala blokada, presjek bi se
     * raspao na fragmente cija je zbirna duzina strogo manja od punog trajanja prozora.
     */
    private function covers(Resource $resource, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $window = IntervalSet::of(new TimeRange($start, $end));
        $available = $this->resourceIntervalSet($resource, $start, $end);
        $windowMinutes = (int) $start->diffInMinutes($end);

        return $available->intersect($window)->totalMinutes() >= $windowMinutes;
    }

    /**
     * @return Collection<int, resource>
     */
    private function matchingResources(Location $location, string $capability): Collection
    {
        return $location->resources()
            ->where('active', true)
            ->get()
            ->filter(function (Resource $resource) use ($capability): bool {
                if ($capability === 'chair') {
                    return $resource->resource_type->value === 'chair';
                }

                return in_array($capability, $resource->capabilities, true);
            })
            ->values();
    }

    private function negativeIntervalSet(Resource $resource, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): IntervalSet
    {
        $window = new TimeRange($rangeStart, $rangeEnd);

        $blocks = ResourceBlock::query()
            ->where('resource_id', $resource->id)
            ->get()
            ->filter(fn (ResourceBlock $block): bool => ! IntervalSet::of($block->slot)->intersect(IntervalSet::of($window))->isEmpty())
            ->map(fn (ResourceBlock $block): TimeRange => $block->slot);

        $reservations = AppointmentResource::query()
            ->where('resource_id', $resource->id)
            ->where('active', true)
            ->get()
            ->filter(fn (AppointmentResource $reservation): bool => ! IntervalSet::of($reservation->slot)->intersect(IntervalSet::of($window))->isEmpty())
            ->map(fn (AppointmentResource $reservation): TimeRange => $reservation->slot);

        return IntervalSet::of(...$blocks->values()->all(), ...$reservations->values()->all());
    }
}
