<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Conditions\Pages;

use App\Domain\Clinical\Record\ConditionService;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\ConditionClinicalStatus;
use App\Filament\Practice\Resources\Conditions\ConditionResource;
use App\Models\Condition;
use App\Models\OrganizationPatientRecord;
use App\Models\Provider;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * tasks.md T203. Kreiranje ide kroz App\Domain\Clinical\Record\ConditionService::record() —
 * isti obrazac kao Medications\Pages\CreateMedication (servis upisuje `record_status = 'draft'`
 * i provjerava spec.md US-03 acceptance).
 *
 * `organization_patient_record_id` je virtuelno polje forme (vidi Schemas\ConditionForm) — ovdje
 * se prevodi u stvaran `patient_identity_id` koji servis očekuje.
 */
class CreateCondition extends CreateRecord
{
    protected static string $resource = ConditionResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $organizationId = app(TenantContext::class)->id();

        if ($organizationId === null) {
            throw new MissingTenantContextException('TenantContext nije postavljen prije kreiranja dijagnoze.');
        }

        $organizationPatientRecordId = $data['organization_patient_record_id'] ?? null;
        $organizationPatientRecord = is_string($organizationPatientRecordId)
            ? OrganizationPatientRecord::query()->find($organizationPatientRecordId)
            : null;

        if (! $organizationPatientRecord instanceof OrganizationPatientRecord) {
            throw new RuntimeException('Karton pacijenta nije pronađen.');
        }

        $effectiveAt = $data['effective_at'] ?? null;
        $onsetDate = $data['onset_date'] ?? null;
        $clinicalStatus = $data['clinical_status'] ?? null;
        $conditionText = $data['condition_text'] ?? null;
        $conditionCode = $data['condition_code'] ?? null;

        /** @var Condition $condition */
        $condition = app(ConditionService::class)->record(
            organizationId: $organizationId,
            patientIdentityId: $organizationPatientRecord->patient_identity_id,
            authorProviderId: self::actingProviderId(),
            conditionText: is_string($conditionText) ? $conditionText : '',
            conditionCode: is_string($conditionCode) ? $conditionCode : null,
            clinicalStatus: is_string($clinicalStatus) ? ConditionClinicalStatus::from($clinicalStatus) : ConditionClinicalStatus::Active,
            onsetDate: is_string($onsetDate) && $onsetDate !== '' ? CarbonImmutable::parse($onsetDate) : null,
            effectiveAt: is_string($effectiveAt) && $effectiveAt !== '' ? CarbonImmutable::parse($effectiveAt) : null,
        );

        return $condition;
    }

    /**
     * Isti obrazac kao Allergies\Pages\CreateAllergy::actingProviderId().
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
