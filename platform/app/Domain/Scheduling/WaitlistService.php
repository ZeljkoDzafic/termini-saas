<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\WaitlistStatus;
use App\Models\Location;
use App\Models\Service;
use App\Models\WaitlistEntry;
use App\Support\Database\Values\TimeRange;

/**
 * T305 / AVAILABILITY-CLOSURES.md "Interakcija sa waitlist i recall funkcijama": kad zatvaranje,
 * odsustvo ili otkazivanje oslobodi termin, pacijent se po zelji stavlja na listu cekanja za prvi
 * slobodan slot iste usluge/lokacije. Status prati tok waiting -> offered -> booked/expired/cancelled.
 */
final class WaitlistService
{
    public function join(
        string $patientIdentityId,
        Service $service,
        ?Location $location = null,
        ?TimeRange $preferredRange = null,
        int $priority = 0,
    ): WaitlistEntry {
        return WaitlistEntry::create([
            'organization_id' => $service->organization_id,
            'patient_identity_id' => $patientIdentityId,
            'service_id' => $service->id,
            'location_id' => $location?->id,
            'preferred_range' => $preferredRange,
            'priority' => $priority,
            'status' => WaitlistStatus::Waiting,
        ]);
    }

    /**
     * Nudi prvi slobodan termin prvom kandidatu sa liste cekanja (najveci prioritet, pa najstariji
     * upis) za datu uslugu/lokaciju — koristi ga CancellationService/NoShowService kad oslobode
     * resurs. Vraca null ako niko ne ceka.
     */
    public function offerFirstMatch(string $serviceId, ?string $locationId): ?WaitlistEntry
    {
        $entry = WaitlistEntry::query()
            ->where('service_id', $serviceId)
            ->when($locationId !== null, fn ($query) => $query->where('location_id', $locationId))
            ->where('status', WaitlistStatus::Waiting)
            ->orderByDesc('priority')
            ->orderBy('created_at')
            ->first();

        if ($entry === null) {
            return null;
        }

        $entry->status = WaitlistStatus::Offered;
        $entry->save();

        return $entry;
    }

    public function markBooked(WaitlistEntry $entry): void
    {
        $entry->status = WaitlistStatus::Booked;
        $entry->save();
    }

    public function expire(WaitlistEntry $entry): void
    {
        $entry->status = WaitlistStatus::Expired;
        $entry->save();
    }

    public function cancel(WaitlistEntry $entry): void
    {
        $entry->status = WaitlistStatus::Cancelled;
        $entry->save();
    }
}
