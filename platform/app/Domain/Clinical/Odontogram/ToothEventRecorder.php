<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Enums\ClinicalRecordStatus;
use App\Models\ToothEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Upisuje tooth_events redove (condition/procedure/material/status) za bilo koji ToothScope.
 * data-model.md "Odontogram": "Trenutno stanje je rezultat posljednjih vazecih dogadjaja" — ovaj
 * recorder samo UPISUJE cinjenice, projekcija trenutnog stanja je posao OdontogramProjector-a.
 */
final class ToothEventRecorder
{
    /**
     * Regija/vilica se razlazu na vise stvarnih FDI zuba (svaki mora ostati validan FDI red —
     * data-model.md eksplicitno kaze "tooth_code: FDI"), pa jedan poziv moze proizvesti vise
     * tooth_events redova. Kad opseg pokriva vise od jednog zuba, svi dobijeni redovi dijele
     * `payload.scope_group` (generisan UUID) kako bi se moglo rekonstruisati da poticu iz iste
     * klinicke radnje (npr. "izbeljivanje cijele gornje vilice").
     *
     * @param  array<string, mixed>  $extraPayload
     * @return list<ToothEvent>
     */
    public function record(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        ToothScope $scope,
        ToothEventType $eventType,
        ToothEventStatus $status,
        ?string $encounterId = null,
        ?string $clinicalCode = null,
        array $extraPayload = [],
        ?CarbonImmutable $effectiveAt = null,
        ?string $supersedesId = null,
    ): array {
        $effectiveAt ??= CarbonImmutable::now();

        ClinicalEventMetadata::assertComplete($organizationId, $authorProviderId, $effectiveAt);

        $teeth = $scope->resolveTeeth();
        $groupId = count($teeth) > 1 ? (string) Str::uuid() : null;
        $allToothCodes = array_map(static fn (FdiToothCode $tooth): string => $tooth->value(), $teeth);

        $events = [];

        foreach ($teeth as $tooth) {
            $surfaces = $scope->surfacesFor($tooth);

            $payload = array_merge($extraPayload, [
                'scope' => $scope->type()->value,
                'status' => $status->value,
            ]);

            if ($groupId !== null) {
                $payload['scope_group'] = $groupId;
                $payload['scope_teeth'] = $allToothCodes;
            }

            $events[] = ToothEvent::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $patientIdentityId,
                'encounter_id' => $encounterId,
                'author_provider_id' => $authorProviderId,
                'dentition' => $tooth->dentition(),
                'tooth_code' => $tooth->value(),
                'surfaces' => array_map(static fn (ToothSurface $surface): string => $surface->value, $surfaces),
                'event_type' => $eventType->value,
                'clinical_code' => $clinicalCode,
                'payload' => $payload,
                'record_status' => ClinicalRecordStatus::Draft,
                'effective_at' => $effectiveAt,
                'supersedes_id' => $supersedesId,
            ]);
        }

        return $events;
    }
}
