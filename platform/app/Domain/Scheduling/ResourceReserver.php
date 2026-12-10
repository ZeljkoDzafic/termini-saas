<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Availability\ResourceAvailabilityResolver;
use App\Models\Location;
use App\Models\Resource;
use App\Models\Service;
use Carbon\CarbonImmutable;

/**
 * Bira konkretne resurse za termin (jedno mjesto za BookingService, HoldService i RescheduleService, ranije tri
 * kopije petlje). Poziva se UNUTAR booking transakcije: sto se ovdje izabere upisuje se u appointment_resources, gdje
 * `EXCLUDE USING gist` jedini garantuje da nikad nisu dva termina na istom resursu (Ustav §5).
 *
 * Po jedan resurs za svaku sposobnost iz `required_capabilities`, a za primarni resurs (`chair`) `resource_quantity`
 * RAZLICITIH resursa (ADR T-0001 korak 2). Redoslijed je deterministican (po id-u) i kod izbora i kod upisa, da dva
 * konkurentna zahtjeva koja traze preklapajuci skup resursa uzimaju zakljucavanje istim redom (bez deadlock-a), a ako do
 * njega ipak dodje, pozivalac ga tretira kao "termin vise nije dostupan" (vidi isExclusionViolation u servisima).
 */
final class ResourceReserver
{
    /**
     * @return list<resource>
     *
     * @throws SlotNoLongerAvailableException
     */
    public static function pick(ResourceAvailabilityResolver $availability, Service $service, Location $location, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $capabilities = array_values(array_unique(['chair', ...($service->required_capabilities ?? [])]));
        $quantity = max(1, (int) $service->resource_quantity);
        $picked = [];

        foreach ($capabilities as $capability) {
            $needed = $capability === 'chair' ? $quantity : 1;
            $free = $availability->availableResourcesFor($location, $capability, $start, $end)
                ->reject(static fn (Resource $r): bool => isset($picked[$r->id]))
                ->sortBy('id')
                ->values();

            if ($free->count() < $needed) {
                throw new SlotNoLongerAvailableException(sprintf('Nema dovoljno slobodnih resursa za sposobnost "%s" u trazenom terminu (treba %d).', $capability, $needed));
            }

            foreach ($free->take($needed) as $resource) {
                $picked[$resource->id] = $resource;
            }
        }

        ksort($picked);

        return array_values($picked);
    }
}
