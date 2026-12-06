<?php

declare(strict_types=1);

namespace App\Domain\Emergency;

use App\Events\DutyShiftPublished;
use App\Models\EmergencyDutyShift;
use App\Models\Location;
use App\Support\Database\Values\TimeRange;
use Illuminate\Database\QueryException;

/**
 * T901: CRUD + publish workflow za `emergency_duty_shifts` (ADR-0010 — dezurstvo je interval, ne
 * usluga). Smjena se kreira kao draft (published=false, DB default) i ostaje nejavna dok se
 * eksplicitno ne objavi; nepublikovana smjena se NIKAD ne prikazuje javno (EMERGENCY-CARE.md
 * "Dezurni raspored"), sto EmergencyRouter garantuje time sto njegov upit uvijek filtrira
 * `published = true`.
 */
final class DutyShiftService
{
    public function create(
        Location $location,
        TimeRange $slot,
        bool $walkInOnly = true,
        ?string $contactPhone = null,
        ?string $providerId = null,
    ): EmergencyDutyShift {
        return EmergencyDutyShift::create([
            'organization_id' => $location->organization_id,
            'location_id' => $location->id,
            'provider_id' => $providerId,
            'slot' => $slot,
            'walk_in_only' => $walkInOnly,
            'contact_phone' => $contactPhone,
            'published' => false,
        ]);
    }

    /**
     * Objavljuje smjenu. Ako se preklapa sa vec objavljenom smjenom na istoj lokaciji, DB
     * exclusion constraint puca sa SQLSTATE 23P01, sto ovaj servis pretvara u domenski
     * OverlappingDutyShiftException — vidi taj fajl za razlog zasto samo pri publish tranziciji.
     */
    public function publish(EmergencyDutyShift $shift): void
    {
        $shift->published = true;

        try {
            $shift->save();
        } catch (QueryException $e) {
            if ($this->isExclusionViolation($e)) {
                throw new OverlappingDutyShiftException(previous: $e);
            }

            throw $e;
        }

        event(new DutyShiftPublished((string) $shift->id));
    }

    public function unpublish(EmergencyDutyShift $shift): void
    {
        $shift->published = false;
        $shift->save();
    }

    private function isExclusionViolation(QueryException $e): bool
    {
        if ($e->getCode() === '23P01') {
            return true;
        }

        $errorInfo = $e->errorInfo ?? null;

        return is_array($errorInfo) && ($errorInfo[0] ?? null) === '23P01';
    }
}
