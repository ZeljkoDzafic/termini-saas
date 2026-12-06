<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Medications\Pages;

use App\Domain\Clinical\Record\MedicationService;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\MedicationStatus;
use App\Filament\Practice\Resources\Medications\MedicationResource;
use App\Models\Medication;
use App\Models\OrganizationPatientRecord;
use App\Models\Provider;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * tasks.md T203. Kreiranje ide kroz App\Domain\Clinical\Record\MedicationService::record()
 * umjesto plain Eloquent create() — servis provjerava spec.md US-03 acceptance
 * (App\Domain\Clinical\Shared\ClinicalEventMetadata) i uvijek upisuje `record_status = 'draft'`
 * (Ustav §4 versionisanje, vidi Pages\EditMedication za brane nad potpisanim zapisom).
 *
 * `organization_patient_record_id` je virtuelno polje forme (vidi Schemas\MedicationForm) — ovdje
 * se prevodi u stvaran `patient_identity_id` koji servis očekuje.
 */
class CreateMedication extends CreateRecord
{
    protected static string $resource = MedicationResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $organizationId = app(TenantContext::class)->id();

        if ($organizationId === null) {
            throw new MissingTenantContextException('TenantContext nije postavljen prije kreiranja lijeka.');
        }

        $organizationPatientRecordId = $data['organization_patient_record_id'] ?? null;
        $organizationPatientRecord = is_string($organizationPatientRecordId)
            ? OrganizationPatientRecord::query()->find($organizationPatientRecordId)
            : null;

        if (! $organizationPatientRecord instanceof OrganizationPatientRecord) {
            throw new RuntimeException('Karton pacijenta nije pronađen.');
        }

        $effectiveAt = $data['effective_at'] ?? null;
        $status = $data['medication_status'] ?? null;
        $medicationText = $data['medication_text'] ?? null;
        $medicationCode = $data['medication_code'] ?? null;
        $dosageText = $data['dosage_text'] ?? null;

        /** @var Medication $medication */
        $medication = app(MedicationService::class)->record(
            organizationId: $organizationId,
            patientIdentityId: $organizationPatientRecord->patient_identity_id,
            authorProviderId: self::actingProviderId(),
            medicationText: is_string($medicationText) ? $medicationText : '',
            medicationCode: is_string($medicationCode) ? $medicationCode : null,
            dosageText: is_string($dosageText) ? $dosageText : null,
            status: is_string($status) ? MedicationStatus::from($status) : MedicationStatus::Active,
            effectiveAt: is_string($effectiveAt) && $effectiveAt !== '' ? CarbonImmutable::parse($effectiveAt) : null,
        );

        return $medication;
    }

    /**
     * Isti obrazac kao Allergies\Pages\CreateAllergy::actingProviderId() — CurrentUserContext
     * nosi user_id, prevodi se u providers.id preko User::provider() (HasOne).
     */
    private static function actingProviderId(): string
    {
        $userId = app(CurrentUserContext::class)->id();

        $providerId = $userId === null
            ? null
            : Provider::query()->where('user_id', $userId)->value('id');

        if (! is_string($providerId)) {
            throw new RuntimeException('Trenutni korisnik nema pridružen Provider profil — klinički zapis zahtijeva autora.');
        }

        return $providerId;
    }
}
