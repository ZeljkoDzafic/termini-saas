<?php

declare(strict_types=1);

namespace App\Domain\Availability;

/**
 * AVAILABILITY-CLOSURES.md "Reschedule workflow" korak 2 — tri jedine dozvoljene eksplicitne
 * odluke za termin pogodjen zatvaranjem/odsustvom. Namjerno NIJE u app/Enums (taj direktorij nije
 * u dosegu ovog zadatka i rezervisan je za enume koji ogledaju PostgreSQL CHECK/ENUM tipove iz
 * db/schema.sql) — ovo je cisto domenski/aplikacioni koncept bez odgovarajuce DB kolone.
 */
enum AppointmentImpactResolution: string
{
    /** Sistem ponudi nove slotove; osoblje/pacijent bira novi termin kod istog pruzaoca. */
    case ProposeReschedule = 'propose_reschedule';

    /** Termin ostaje u istom terminu, ali ga preuzima drugi pruzalac (kompetencija/kapacitet dozvoljavaju). */
    case ReassignProvider = 'reassign_provider';

    /** Termin se otkazuje uz obavezno obavjestenje pacijentu. */
    case CancelWithNotice = 'cancel_with_notice';
}
