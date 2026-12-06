<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Allergies\Pages;

use App\Domain\Clinical\Record\AllergyService;
use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\Allergies\AllergyResource;
use App\Models\Allergy;
use App\Models\OrganizationPatientRecord;
use App\Models\Provider;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * tasks.md T203. Kreiranje ide kroz App\Domain\Clinical\Record\AllergyService::record() umjesto
 * plain Eloquent create() — servis obavezno provjerava spec.md US-03 acceptance ("svaki klinički
 * zapis ima autora, ordinaciju i vrijeme", App\Domain\Clinical\Shared\ClinicalEventMetadata) i
 * ODMAH osvježava organization_patient_records.alerts_summary tako da kritična alergija bude
 * vidljiva na vrhu kartona bez dodatnog koraka.
 *
 * `organization_patient_record_id` je virtuelno polje forme (vidi Schemas\AllergyForm) — ovdje se
 * prevodi u stvaran `patient_identity_id` koji servis očekuje.
 */
class CreateAllergy extends CreateRecord
{
    protected static string $resource = AllergyResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $organizationId = app(TenantContext::class)->id();

        if ($organizationId === null) {
            throw new MissingTenantContextException('TenantContext nije postavljen prije kreiranja alergije.');
        }

        $organizationPatientRecordId = $data['organization_patient_record_id'] ?? null;
        $organizationPatientRecord = is_string($organizationPatientRecordId)
            ? OrganizationPatientRecord::query()->find($organizationPatientRecordId)
            : null;

        if (! $organizationPatientRecord instanceof OrganizationPatientRecord) {
            throw new RuntimeException('Karton pacijenta nije pronađen.');
        }

        $recordedAt = $data['recorded_at'] ?? null;
        $substanceText = $data['substance_text'] ?? null;
        $substanceCode = $data['substance_code'] ?? null;
        $criticality = $data['criticality'] ?? null;
        $reaction = $data['reaction'] ?? null;
        $verificationStatus = $data['verification_status'] ?? null;

        /** @var Allergy $allergy */
        $allergy = app(AllergyService::class)->record(
            organizationId: $organizationId,
            patientIdentityId: $organizationPatientRecord->patient_identity_id,
            substanceText: is_string($substanceText) ? $substanceText : '',
            recordedByProviderId: self::actingProviderId(),
            substanceCode: is_string($substanceCode) ? $substanceCode : null,
            criticality: is_string($criticality) ? $criticality : null,
            reaction: is_string($reaction) ? $reaction : null,
            verificationStatus: is_string($verificationStatus) ? $verificationStatus : 'unconfirmed',
            recordedAt: is_string($recordedAt) && $recordedAt !== '' ? CarbonImmutable::parse($recordedAt) : null,
        );

        return $allergy;
    }

    /**
     * Provider koji trenutno djeluje — CurrentUserContext nosi samo user_id (isti obrazac kao
     * ostatak Filament Practice panela), ovdje se prevodi u providers.id preko User::provider()
     * (HasOne). Alergija MORA imati autora (spec.md US-03 acceptance), pa se korisnik bez
     * pridruženog Provider profila ovdje eksplicitno odbija umjesto tihog upisa NULL.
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
