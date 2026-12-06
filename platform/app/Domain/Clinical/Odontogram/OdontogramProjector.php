<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

use App\Enums\ClinicalRecordStatus;
use App\Models\ToothEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * data-model.md "Odontogram": "Trenutno stanje je rezultat posljednjih vazecih dogadjaja, uz
 * pravila prioriteta i korekcije." Odontogram NIJE mutabilan JSON blob — ovo je projekcija
 * iznad tooth_events (plan.md "Klinicki model").
 *
 * Pravila prioriteta primjenjena ovdje:
 *
 *  1. entered_in_error se ISKLJUCUJE UVIJEK, na svakom datumu — to je pogresno unesen podatak,
 *     nikad nije bio "vazeci" ni u jednom trenutku (US-04/US-03 acceptance).
 *  2. corrected se iskljucuje iz TRENUTNOG prikaza (asOf=null); kod istorijskog prikaza (asOf
 *     zadan) NE iskljucuje se automatski po record_status, jer je red koji je DANAS "corrected"
 *     mogao biti jedina vazeca verzija NA TAJ DATUM (prije nego je ispravljen) — to je razlika
 *     izmedju "trenutno stanje" i "istorijski prikaz na dan X" (spec.md US-04: "istorija se moze
 *     filtrirati po datumu").
 *  3. supersedes_id lanac: red koji je supersedes_id meta NEKOG DRUGOG reda KOJI JE TAKODJE
 *     "vidljiv" u zadatom vremenskom prozoru (effective_at <= asOf) se iskljucuje — pobjedjuje
 *     noviji nasljednik u lancu.
 *  4. Za redove koji NISU povezani supersedes_id lancem ali opisuju ISTU dimenziju (isti zub,
 *     ista povrsina, isti event_type) — noviji effective_at pobjedjuje ("noviji effective_at
 *     pobjedjuje").
 *  5. planned i completed se prikazuju odvojeno (vidi OdontogramSnapshot::planned()/completed()).
 */
final class OdontogramProjector
{
    public function project(
        string $patientIdentityId,
        ?string $organizationId = null,
        ?CarbonImmutable $asOf = null,
    ): OdontogramSnapshot {
        $query = ToothEvent::query()->where('patient_identity_id', $patientIdentityId);

        if ($organizationId !== null) {
            $query->where('organization_id', $organizationId);
        }

        // Pravilo 1.
        $query->where('record_status', '!=', ClinicalRecordStatus::EnteredInError->value);

        // Pravilo 2.
        if ($asOf === null) {
            $query->where('record_status', '!=', ClinicalRecordStatus::Corrected->value);
        } else {
            $query->where('effective_at', '<=', $asOf);
        }

        /** @var Collection<int, ToothEvent> $events */
        $events = $query->orderBy('effective_at')->get();

        // Pravilo 3: iskljuci redove koji su supersedes_id meta nekog DRUGOG reda unutar istog
        // (vec vremenski filtriranog) skupa.
        $supersededIds = $events->pluck('supersedes_id')->filter()->flip();
        $heads = $events->reject(
            static fn (ToothEvent $event): bool => $supersededIds->has($event->id)
        )->values();

        // Pravilo 4: unutar preostalih redova, grupisi po (zub, povrsina, event_type) i zadrzi
        // samo najnoviji effective_at po grupi.
        /** @var array<string, array{event: ToothEvent, surface: ?string}> $winners */
        $winners = [];

        foreach ($heads as $event) {
            $surfaceList = $event->surfaces === [] ? [null] : $event->surfaces;

            foreach ($surfaceList as $surface) {
                // Sifra nalaza je dio kljuca: krunica i lijecenje kanala (oba 'procedure') ili
                // implantat i krunica su nezavisne cinjenice o istom zubu, ne zamjena jedna druge.
                $key = $event->tooth_code.'|'.($surface ?? '_').'|'.$event->event_type.'|'.($event->clinical_code ?? '_');
                $existing = $winners[$key] ?? null;

                if ($existing === null || $event->effective_at->greaterThan($existing['event']->effective_at)) {
                    $winners[$key] = ['event' => $event, 'surface' => $surface];
                }
            }
        }

        $entries = [];

        foreach ($winners as $winner) {
            $event = $winner['event'];
            $surface = $winner['surface'];

            $entries[] = new ToothStateEntry(
                tooth: FdiToothCode::fromString($event->tooth_code),
                surface: $surface !== null ? ToothSurface::from($surface) : null,
                eventType: ToothEventType::from($event->event_type),
                // payload je proizvoljan jsonb (array<string, mixed>) — 'status' unutar njega
                // nije zaseban model property, pa PHPStan ne moze znati da je uvijek string.
                // @phpstan-ignore-next-line cast.string
                status: ToothEventStatus::from((string) ($event->payload['status'] ?? ToothEventStatus::Observed->value)),
                clinicalCode: $event->clinical_code,
                effectiveAt: $event->effective_at,
                organizationId: $event->organization_id,
                sourceToothEventId: $event->id,
            );
        }

        return new OdontogramSnapshot($entries);
    }
}
