<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Domain\Clinical\Patient\Exceptions\MergeNotConfirmedException;
use App\Models\AccessAuditLog;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * T202 / FR-003: spajanje SAMO uz eksplicitnu potvrdu, sa audit tragom i mogucnoscu pregleda
 * sta je spojeno. Ovo je JEDINI put kroz koji se dva patient_identities reda mogu spojiti —
 * PatientDeduplicator::findCandidates() nikad ne poziva ovo sam.
 *
 * Klinicki zapis ostaje vlasnistvo ordinacije koja ga je kreirala (data-model.md "Vlasnistvo");
 * spajanje mijenja SAMO koji globalni patient_identity je roditelj organization_patient_records
 * reda, nikad sadrzaj kliconickih tabela.
 */
final class PatientMerger
{
    public function merge(
        string $survivorPatientIdentityId,
        string $duplicatePatientIdentityId,
        string $confirmedByUserId,
        string $reason,
    ): PatientIdentity {
        if (trim($confirmedByUserId) === '') {
            throw MergeNotConfirmedException::missingConfirmation();
        }

        if ($survivorPatientIdentityId === $duplicatePatientIdentityId) {
            throw new InvalidArgumentException('Prezivjeli i duplikat ne mogu biti isti identitet.');
        }

        $survivor = PatientIdentity::findOrFail($survivorPatientIdentityId);
        $duplicate = PatientIdentity::findOrFail($duplicatePatientIdentityId);

        return DB::transaction(function () use ($survivor, $duplicate, $confirmedByUserId, $reason): PatientIdentity {
            // Platform-nivo operacija koja po definiciji prelazi granice pojedinacnog tenant
            // konteksta — withoutTenantScope() je dokumentovani escape hatch za ovakve slucajeve
            // (App\Support\Tenancy\BelongsToTenant).
            $duplicateRecords = OrganizationPatientRecord::withoutTenantScope()
                ->where('patient_identity_id', $duplicate->id)
                ->get();

            $moved = [];
            $skippedDueToConflict = [];

            foreach ($duplicateRecords as $record) {
                // UNIQUE(organization_id, patient_identity_id) — ako prezivjeli VEC ima zapis u
                // istoj ordinaciji, ne mozemo prebaciti duplikatov red bez krsenja constrainta;
                // taj red ostaje "osirocen" pod duplikatom i zahtijeva rucni pregled.
                $conflict = OrganizationPatientRecord::withoutTenantScope()
                    ->where('organization_id', $record->organization_id)
                    ->where('patient_identity_id', $survivor->id)
                    ->exists();

                if ($conflict) {
                    $skippedDueToConflict[] = $record->id;

                    continue;
                }

                OrganizationPatientRecord::withoutTenantScope()
                    ->whereKey($record->id)
                    ->update(['patient_identity_id' => $survivor->id]);

                $moved[] = $record->id;
            }

            AccessAuditLog::create([
                'occurred_at' => now(),
                'actor_user_id' => $confirmedByUserId,
                'patient_identity_id' => $survivor->id,
                'action' => 'patient_merge',
                'resource_type' => 'patient_identity',
                'resource_id' => $duplicate->id,
                'purpose' => $reason,
                'result' => 'confirmed',
                'context' => [
                    'survivor_patient_identity_id' => $survivor->id,
                    'duplicate_patient_identity_id' => $duplicate->id,
                    'moved_organization_patient_record_ids' => $moved,
                    'skipped_due_to_conflict_ids' => $skippedDueToConflict,
                ],
            ]);

            return $survivor->refresh();
        });
    }

    /**
     * Pregled sta je spojeno za dati identitet — koristi se za review/audit (T202 acceptance).
     *
     * @return Collection<int, AccessAuditLog>
     */
    public function history(string $patientIdentityId): Collection
    {
        return AccessAuditLog::query()
            ->where('action', 'patient_merge')
            ->where(function ($query) use ($patientIdentityId): void {
                $query->where('patient_identity_id', $patientIdentityId)
                    ->orWhere('resource_id', $patientIdentityId);
            })
            ->orderBy('occurred_at')
            ->get();
    }
}
