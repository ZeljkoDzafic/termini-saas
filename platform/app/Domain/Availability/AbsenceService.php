<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Events\ProviderAbsenceRecorded;
use App\Models\ProviderAbsence;
use App\Models\ProviderEngagement;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;

/**
 * T1005: CRUD za `provider_absences`. Vidljivost (busy_mask_only/details, cross-practice) je
 * odgovornost CrossPracticeBusyMask — ovaj servis se fokusira na kreiranje/validaciju samog
 * odsustva, posebno na edge case iz AVAILABILITY-CLOSURES.md "Edge case-ovi": "odsustvo duže od
 * trajanja angažmana se skraćuje na kraj angažmana; sistem upozorava osoblje na nekonzistentnost
 * umjesto tihog produžavanja."
 *
 * Odabrano ponasanje (dokumentovano, ne slucajno): SKRACIVANJE na kraj angazmana, ne odbijanje —
 * jer angazman moze isteci nakon sto je odsustvo vec uneseno (npr. stomatolog najavi bolovanje pa
 * mu ugovor istekne prije kraja bolovanja), a odbijanje bi blokiralo unos legitimnog odsustva.
 * `clipped` zastavica u povratnoj vrijednosti je EKSPLICITNO upozorenje pozivaocu (staff UI), ne
 * tiho ponasanje.
 */
final class AbsenceService
{
    /**
     * @param  array<string, mixed>  $attributes  absence_type, slot (TimeRange), visibility,
     *                                            cross_practice_shared, note — bez provider_id/
     *                                            organization_id, koji dolaze iz $engagement.
     * @return array{absence: ProviderAbsence, clipped: bool}
     */
    public function createWithinEngagement(ProviderEngagement $engagement, array $attributes): array
    {
        /** @var TimeRange $requestedSlot */
        $requestedSlot = $attributes['slot'];
        [$slot, $clipped] = $this->clipToEngagementEnd($engagement, $requestedSlot);

        $absence = ProviderAbsence::create([
            ...$attributes,
            'provider_id' => $engagement->provider_id,
            'organization_id' => $engagement->organization_id,
            'slot' => $slot,
        ]);

        event(new ProviderAbsenceRecorded((string) $absence->id, $clipped));

        return ['absence' => $absence, 'clipped' => $clipped];
    }

    /**
     * @return array{0: TimeRange, 1: bool}
     */
    private function clipToEngagementEnd(ProviderEngagement $engagement, TimeRange $slot): array
    {
        if ($engagement->ends_on === null || $slot->end === null) {
            return [$slot, false];
        }

        // Angazman nema svoj timezone (vise lokacija moguce); kraj angazmana se racuna kao pocetak
        // dana NAKON ends_on, u UTC — isti obrazac kao ProviderAvailabilityResolver::engagementWindow
        // (koje ends_on datum tretira kao zadnji VALJANI dan, exclusive granica je dan poslije).
        // Precizniji izracun bi zahtijevao lokaciju angazmana sto ovaj servis namjerno ne
        // pretpostavlja (engagement->location_id moze biti null za angazman koji pokriva vise
        // lokacija organizacije).
        $engagementEnd = CarbonImmutable::parse($engagement->ends_on->toDateString().' 00:00:00', 'UTC')->addDay();

        if ($slot->end->lessThanOrEqualTo($engagementEnd)) {
            return [$slot, false];
        }

        return [new TimeRange($slot->start, $engagementEnd, $slot->startInclusive, false), true];
    }
}
