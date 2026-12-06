<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Models\Allergy;
use App\Models\OrganizationPatientRecord;

/**
 * spec.md US-03 acceptance: "kritična alergija je vidljiva na vrhu kartona" —
 * organization_patient_records.alerts_summary (jsonb).
 *
 * refresh() PRERACUNAVA cijelu listu iz trenutnih allergies zapisa umjesto inkrementalnog
 * azuriranja — jednostavnije i ne moze "driftovati" u odnosu na izvor istine (allergies tabela).
 *
 * FHIR AllergyIntolerance.criticality koristi 'low'|'high'|'unable-to-assess'
 * (data-model.md FHIR mapiranje: allergy → AllergyIntolerance); 'high' se ovdje tretira kao
 * "kriticna" alergija koja mora biti na vrhu liste.
 */
final class PatientAlertsSummary
{
    private const string CRITICAL_LEVEL = 'high';

    public function refresh(OrganizationPatientRecord $record): OrganizationPatientRecord
    {
        $allergies = Allergy::query()
            ->where('organization_id', $record->organization_id)
            ->where('patient_identity_id', $record->patient_identity_id)
            ->orderBy('recorded_at')
            ->get();

        /** @var list<array{type: string, text: string, criticality: string|null, critical: bool, recorded_at: string}> $items */
        $items = $allergies->map(static fn (Allergy $allergy): array => [
            'type' => 'allergy',
            'text' => $allergy->substance_text,
            'criticality' => $allergy->criticality,
            'critical' => $allergy->criticality === self::CRITICAL_LEVEL,
            'recorded_at' => $allergy->recorded_at->toIso8601String(),
        ])->all();

        // Stabilan sort (PHP usort je stabilan od 8.0): kriticne prve, ostalo zadrzava
        // hronoloski redoslijed iz upita iznad.
        usort($items, static fn (array $a, array $b): int => (int) $b['critical'] <=> (int) $a['critical']);

        $record->alerts_summary = $items;
        $record->save();

        return $record;
    }
}
