<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Models\Appointment;
use App\Models\Location;
use Illuminate\Support\Facades\URL;

/**
 * Linkovi rezervacije stola: stranica za rezervaciju lokacije i potpisan link gosta za pregled, izmjenu i otkaz (bez prijave, vazi do kraja boravka).
 */
final class TableReservationLinks
{
    public static function bookUrl(Location $location): ?string
    {
        return $location->public_slug !== null && $location->public_slug !== '' ? route('public.table-booking', ['slug' => $location->public_slug]) : null;
    }

    public static function manageUrl(Appointment $appointment): ?string
    {
        $end = $appointment->slot->end;

        if ($end === null || $end->isPast()) {
            return null;
        }

        return URL::temporarySignedRoute('table.reservation.show', $end, [
            'organization' => $appointment->organization_id,
            'appointment' => $appointment->id,
        ]);
    }
}
