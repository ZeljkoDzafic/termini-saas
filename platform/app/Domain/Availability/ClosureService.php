<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Events\ClosureAnnounced;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;

/**
 * T1003/ADR-0011: CRUD + publish workflow za `location_closures`, i negativan IntervalSet koji
 * AvailabilityEngine i OpenNowChecker koriste za "zatvaranje blokira booking/otvorenost".
 *
 * Namjerno koristi `withoutTenantScope()` sa EKSPLICITNIM filterom po location_id/organization_id
 * (nikad "vrati sve") — AVAILABILITY-CLOSURES.md "Pregled entiteta" navodi `location_closures` kao
 * javno vidljivo (lokalizovana poruka na profilu), pa citanje objavljenih zatvaranja ne zavisi od
 * toga da li pozivalac ima TenantContext postavljen. Ovo je preduslov da ZADATAK 5
 * (AvailabilityOpenNowResolver) radi i u potpuno neautentikovanom javnom toku, isto kao privremeni
 * LocationOpeningHoursOpenNowResolver koji zamjenjuje.
 */
final class ClosureService
{
    public function __construct(private readonly ClosureImpactAnalyzer $impactAnalyzer = new ClosureImpactAnalyzer) {}

    /**
     * Negativan interval zatvaranja koja BLOKIRAJU booking (published=true, blocks_booking=true),
     * za datu lokaciju ILI za cijelu organizaciju (location_id IS NULL — kolektivno zatvaranje).
     */
    public function blockingIntervalSet(Location $location, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): IntervalSet
    {
        $window = new TimeRange($rangeStart, $rangeEnd);

        $closures = LocationClosure::withoutTenantScope()
            ->where(fn ($query) => $query->where('location_id', $location->id)->orWhere(function ($q) use ($location) {
                $q->whereNull('location_id')->where('organization_id', $location->organization_id);
            }))
            ->where('published', true)
            ->where('blocks_booking', true)
            ->get()
            ->filter(fn (LocationClosure $closure): bool => ! IntervalSet::of($closure->period)->intersect(IntervalSet::of($window))->isEmpty())
            ->map(fn (LocationClosure $closure): TimeRange => $closure->period)
            ->values()
            ->all();

        return IntervalSet::of(...$closures);
    }

    /**
     * Objavljuje zatvaranje. ADR-0011/AVAILABILITY-CLOSURES.md "Reschedule workflow": objavljivanje
     * se NE zavrsava dok nisu pokrivene sve pogodjene potvrdjene termine — ako ih ima, baca
     * UnresolvedAppointmentImpactException umjesto da tiho objavi i ostavi termine "u vazduhu".
     * Pozivalac (staff UI) mora prvo provesti svaki pogodjeni termin kroz RescheduleWorkflow.
     */
    public function publish(LocationClosure $closure): void
    {
        $impacted = $this->impactAnalyzer->impactedAppointments($closure);

        if ($impacted->isNotEmpty()) {
            throw new UnresolvedAppointmentImpactException(array_values($impacted->all()));
        }

        $closure->published = true;
        $closure->save();

        event(new ClosureAnnounced((string) $closure->id));
    }

    public function unpublish(LocationClosure $closure): void
    {
        $closure->published = false;
        $closure->save();
    }
}
