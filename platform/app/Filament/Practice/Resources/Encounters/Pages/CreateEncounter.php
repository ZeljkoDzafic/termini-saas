<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Encounters\Pages;

use App\Domain\Clinical\Record\EncounterService;
use App\Domain\Clinical\Shared\MissingClinicalEventMetadataException;
use App\Filament\Practice\Resources\Encounters\EncounterResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * Kreiranje IDE ISKLJUČIVO kroz EncounterService::open() (uvijek 'draft' status po servisu),
 * nikad kroz Filament-ov podrazumijevani `static::getModel()::create($data)` — vidi klasni
 * komentar App\Domain\Clinical\Record\EncounterService i EncounterResource. organization_id
 * dolazi iz TenantContext, nikad sa forme.
 */
class CreateEncounter extends CreateRecord
{
    protected static string $resource = EncounterResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $patientIdentityId = $data['patient_identity_id'] ?? null;
        $providerId = $data['provider_id'] ?? null;
        $locationId = $data['location_id'] ?? null;
        $startedAt = $data['started_at'] ?? null;

        try {
            return app(EncounterService::class)->open(
                organizationId: (string) app(TenantContext::class)->id(),
                patientIdentityId: is_string($patientIdentityId) ? $patientIdentityId : '',
                providerId: is_string($providerId) ? $providerId : '',
                locationId: is_string($locationId) && $locationId !== '' ? $locationId : null,
                startedAt: is_string($startedAt) && $startedAt !== '' ? CarbonImmutable::parse($startedAt) : null,
            );
        } catch (MissingClinicalEventMetadataException $e) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.kreiranje_odbijeno_nedostaju_obavezni_podaci_sus'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
