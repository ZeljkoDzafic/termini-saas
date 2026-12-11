<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\Location;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;

/**
 * Implementira 8 koraka booking algoritma iz plan.md § "Booking algoritam":
 *
 *   1. Odredi uslugu i procijenjeno trajanje.
 *   2. Filtriraj pružaoce po lokaciji, angažmanu i kompetenciji.
 *   3. Izračunaj njihove intervale dostupnosti iz `engagement_schedules`.
 *   4. Presijeci sa radnim vremenom lokacije i dostupnošću stolice/opreme.
 *   5. Oduzmi blokade, odsustva, postojeće termine i buffere.
 *   6. Ponudi slot (ili waitlist — to je odgovornost SlotFinder/WaitlistService).
 *   7. Pri rezervaciji ponovo provjeri unutar transakcije (BookingService::confirm()).
 *   8. Hitni kanal smije koristiti rezervisane slotove koje javni booking ne vidi.
 *
 * Ova klasa implementira korake 1-6 i 8 (izracunavanje ponude slotova); korak 7 (ponovna
 * provjera + upis) je namjerno u Scheduling domenu (BookingService), jer zahtijeva transakciju i
 * pisanje, ne samo citanje dostupnosti.
 */
final class AvailabilityEngine
{
    public function __construct(
        private readonly OpeningHoursResolver $openingHours,
        private readonly ProviderAvailabilityResolver $providerAvailability,
        private readonly ResourceAvailabilityResolver $resourceAvailability,
        private readonly ClosureService $closures = new ClosureService,
    ) {}

    /**
     * @return list<Slot>
     */
    public function findSlots(
        Service $service,
        Location $location,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        bool $includeEmergencyReserved = false,
        ?Provider $onlyProvider = null,
    ): array {
        // Korak 1: usluga i trajanje. BUG NADJEN U PREKINUTOM RADU (fix): buffer_before_min/
        // buffer_after_min imaju DB default 0 (schema.sql sekcija 06), ali Eloquent::create() ne
        // osvjezava model tim defaultom u memoriji — Service kreiran bez eksplicitnih buffer
        // vrijednosti bi ovdje imao null i srusio shrinkEdges() (type error, ocekuje int).
        $duration = $service->duration_min;
        $bufferBefore = $service->buffer_before_min ?? 0;
        $bufferAfter = $service->buffer_after_min ?? 0;

        // Korak 4 (dio): radno vrijeme lokacije minus objavljena zatvaranja koja blokiraju booking.
        $locationPositive = $this->openingHours->resolve($location, $rangeStart, $rangeEnd)
            ->subtract($this->closures->blockingIntervalSet($location, $rangeStart, $rangeEnd));

        if ($locationPositive->isEmpty()) {
            return [];
        }

        // Korak 4 (dio): mora postojati bar jedan slobodan resurs za svaku obaveznu sposobnost.
        // 'chair' je uvijek implicitno obavezan (Ustav §5), required_capabilities dodaje ostalo.
        // BUG NADJEN U PREKINUTOM RADU (fix): required_capabilities ima DB default '[]'::jsonb
        // (schema.sql sekcija 06), ali Eloquent::create() ne osvjezava atribute DB-nivo default
        // vrijednostima nakon insert-a — model kreiran BEZ eksplicitnog required_capabilities u
        // memoriji ima null, ne [], sto je ovdje rusilo unpacking (`...null`). Odbrambeni `?? []`
        // pokriva i taj slucaj i (teorijski) NULL kolonu.
        $requiredCapabilities = array_values(array_unique([
            'chair',
            ...($service->required_capabilities ?? []),
        ]));

        // $requiredCapabilities uvijek sadrzi bar 'chair' (dodano gore), pa se petlja izvrsi
        // bar jednom i $resourcePositive je uvijek dodijeljen prije provjere ispod — bez potrebe
        // za nullable inicijalizacijom/??= (PHPStan bug fix pronadjen u naslijedjenom kodu:
        // "Variable $resourcePositive on left side of ??= always exists and is not nullable").
        $resourcePositive = IntervalSet::empty();
        $firstCapability = true;

        foreach ($requiredCapabilities as $capability) {
            // ADR T-0001 korak 2: primarni resurs moze trebati u vise primjeraka istovremeno (`resource_quantity`).
            $capabilitySet = $capability === 'chair' && $service->resource_quantity > 1
                ? $this->resourceAvailability->atLeastAvailableForCapability($location, $capability, $service->resource_quantity, $rangeStart, $rangeEnd)
                : $this->resourceAvailability->anyAvailableForCapability($location, $capability, $rangeStart, $rangeEnd);
            $resourcePositive = $firstCapability ? $capabilitySet : $resourcePositive->intersect($capabilitySet);
            $firstCapability = false;
        }

        if ($resourcePositive->isEmpty()) {
            return [];
        }

        // Korak 2: pruzaoci angazovani na ovoj lokaciji, sa bookingom omogucenim.
        // $onlyProviderId se cita PRIJE when() jer PHPStan ne prati da je $onlyProvider !== null
        // (prvi argument when()) vec vazi unutar zatvaranja (arrow fn hvata spoljni tip u
        // trenutku definicije, ne u trenutku eventualnog poziva) — isti podatak, bez promjene
        // ponasanja upita.
        $onlyProviderId = $onlyProvider?->id;
        $engagements = ProviderEngagement::query()
            ->where('location_id', $location->id)
            ->where('booking_enabled', true)
            ->when($onlyProviderId !== null, fn ($query) => $query->where('provider_id', $onlyProviderId))
            ->get();

        $slots = [];
        $phasePlan = PhasePlan::forService($service);

        foreach ($engagements as $engagement) {
            // Korak 3 + 5 (dio): raspored angazmana minus odsustvo minus postojece zauzece.
            $providerAvailable = $this->providerAvailability->resolve($engagement, $location, $rangeStart, $rangeEnd);

            // Usluga sa fazama (ADR T-0001 korak 3): osoblje samo u aktivnim fazama, lokacija i resursi cijelo vrijeme.
            if ($phasePlan instanceof PhasePlan) {
                foreach ($phasePlan->slots($providerAvailable, $locationPositive->intersect($resourcePositive), $bufferBefore, $bufferAfter) as $range) {
                    if ($range->start !== null && $range->end !== null) {
                        $slots[] = new Slot(
                            providerId: (string) $engagement->provider_id,
                            locationId: (string) $location->id,
                            serviceId: (string) $service->id,
                            start: $range->start,
                            end: $range->end,
                        );
                    }
                }

                continue;
            }

            // Korak 4 (presjek) + 4/5 (presjek sa resursima).
            $combined = $providerAvailable
                ->intersect($locationPositive)
                ->intersect($resourcePositive);

            if ($combined->isEmpty()) {
                continue;
            }

            // Korak 5 (buffer): buffer smanjuje efektivnu dostupnost UNUTAR svakog neprekinutog
            // komada, ali ga nikad ne prosiruje izvan njega (AVAILABILITY-CLOSURES.md edge case).
            $buffered = $this->shrinkEdges($combined, $bufferBefore, $bufferAfter);

            foreach ($buffered->split($duration) as $range) {
                if ($range->start === null || $range->end === null) {
                    continue;
                }

                $slots[] = new Slot(
                    providerId: (string) $engagement->provider_id,
                    locationId: (string) $location->id,
                    serviceId: (string) $service->id,
                    start: $range->start,
                    end: $range->end,
                );
            }
        }

        usort($slots, static fn (Slot $a, Slot $b): int => $a->start <=> $b->start);

        // Korak 8: hitni kanal vidi i rezervisane slotove; javni/normalni booking ih nikad ne vidi.
        return $this->partitionEmergencyReserved($slots, $location, $service, $includeEmergencyReserved);
    }

    /**
     * Puni buffer_before/buffer_after u trajanje bloka koji treba upisati u
     * provider_busy_intervals/appointment_resources pri potvrdi termina (Scheduling domen) — tako
     * da naredni upiti automatski postuju buffer kroz obicno oduzimanje intervala, bez posebne
     * logike na svakom mjestu gdje se dostupnost racuna.
     */
    public function blockedWindowFor(CarbonImmutable $start, CarbonImmutable $end, int $bufferBeforeMin, int $bufferAfterMin): TimeRange
    {
        return new TimeRange($start->subMinutes($bufferBeforeMin), $end->addMinutes($bufferAfterMin));
    }

    private function shrinkEdges(IntervalSet $set, int $beforeMinutes, int $afterMinutes): IntervalSet
    {
        if ($beforeMinutes === 0 && $afterMinutes === 0) {
            return $set;
        }

        $shrunk = [];

        foreach ($set->ranges() as $range) {
            if ($range->start === null || $range->end === null) {
                continue;
            }

            $start = $range->start->addMinutes($beforeMinutes);
            $end = $range->end->subMinutes($afterMinutes);

            if ($start->lessThan($end)) {
                $shrunk[] = new TimeRange($start, $end);
            }
        }

        return IntervalSet::of(...$shrunk);
    }

    /**
     * @param  list<Slot>  $slots
     * @return list<Slot>
     */
    private function partitionEmergencyReserved(array $slots, Location $location, Service $service, bool $includeEmergencyReserved): array
    {
        $reservePerDay = $service->emergency_reserve_slots_per_day;

        if ($reservePerDay <= 0) {
            return $slots;
        }

        // Grupisanje po (provider, lokalni dan) — kalendarski dan lokacije, ne serverski.
        $groups = [];
        foreach ($slots as $index => $slot) {
            $day = $slot->start->setTimezone($location->timezone)->toDateString();
            $groups[$slot->providerId.'|'.$day][] = $index;
        }

        $reservedIndexes = [];
        foreach ($groups as $indexes) {
            // Hronoloski zadnjih N slotova tog dana su rezervisani za hitni kanal — deterministicno
            // pravilo koje ovaj engine primjenjuje (dokumentovano u ZADATAK 4 EmergencyReserveService).
            $reserved = array_slice($indexes, max(0, count($indexes) - $reservePerDay));
            foreach ($reserved as $i) {
                $reservedIndexes[$i] = true;
            }
        }

        $result = [];
        foreach ($slots as $index => $slot) {
            $isReserved = isset($reservedIndexes[$index]);

            if ($isReserved && ! $includeEmergencyReserved) {
                continue;
            }

            $result[] = $isReserved
                ? new Slot($slot->providerId, $slot->locationId, $slot->serviceId, $slot->start, $slot->end, true)
                : $slot;
        }

        return $result;
    }
}
