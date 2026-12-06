<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\Appointment;
use RuntimeException;

/**
 * ADR-0011 / AVAILABILITY-CLOSURES.md "Reschedule workflow": baca se kad se pokusa objaviti
 * zatvaranje ili odsustvo koje preklapa potvrdjene termine bez eksplicitne odluke (reschedule/
 * reassign/cancel) za SVAKI od njih. Zatvaranje nikad tiho ne otkazuje — ovaj izuzetak je
 * mehanizam koji to sprjecava na nivou aplikacije, prije nego bilo sta stigne do baze.
 */
final class UnresolvedAppointmentImpactException extends RuntimeException
{
    /**
     * @param  list<Appointment>  $impactedAppointments
     */
    public function __construct(public readonly array $impactedAppointments)
    {
        parent::__construct(sprintf(
            '%d potvrđen(ih) termina je pogođeno zatvaranjem/odsustvom i nema donesenu odluku (propose_reschedule/reassign_provider/cancel_with_notice) — objavljivanje je odbijeno.',
            count($impactedAppointments),
        ));
    }
}
