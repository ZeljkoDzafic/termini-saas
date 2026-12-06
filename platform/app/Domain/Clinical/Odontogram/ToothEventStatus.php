<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

/**
 * data-model.md "Odontogram" nabraja tooth_events atribute kao ravnu listu: "dentition;
 * tooth_code; surfaces; event_type: condition/procedure/material/status; status:
 * observed/planned/in_progress/completed/historical/corrected; effective_at i supersedes_id;
 * source organization i author." Ovo "status" je KLINICKI radni status dogadjaja (postoji li,
 * planiran je, zavrsen je...) — RAZLICIT od `tooth_events.record_status`
 * (App\Enums\ClinicalRecordStatus: draft/signed/corrected/entered_in_error), koji je Ustav §4
 * verzionisanje/audit status.
 *
 * schema.sql sekcija 05 NEMA posebnu kolonu za ovaj klinicki status (samo record_status), pa se
 * ova vrijednost cuva u `tooth_events.payload['status']` (jsonb) — ne izmislja se nova DB kolona
 * jer to nije dozvoljeno u okviru ovog zadatka (migracije/schema.sql nisu u domenu ovog agenta).
 *
 * US-04 acceptance "prikaz razlikuje postojeće, planirano, završeno i problem" mapira se u
 * OdontogramSnapshot na kombinaciju ovog statusa i ToothEventType (vidi komentare tamo).
 */
enum ToothEventStatus: string
{
    case Observed = 'observed';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Historical = 'historical';
    case Corrected = 'corrected';
}
