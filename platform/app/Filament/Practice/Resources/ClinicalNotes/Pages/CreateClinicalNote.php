<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClinicalNotes\Pages;

use App\Domain\Clinical\Record\ClinicalNoteService;
use App\Domain\Clinical\Shared\MissingClinicalEventMetadataException;
use App\Filament\Practice\Resources\ClinicalNotes\ClinicalNoteResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Support\Tenancy\TenantContext;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * Kreiranje IDE ISKLJUČIVO kroz ClinicalNoteService::draft() — uvijek 'draft' status, sadržaj
 * (virtuelno polje 'content' sa forme) se šifruje unutar servisa
 * (App\Domain\Clinical\Shared\EncryptedBinary), nikad kroz Filament-ov podrazumijevani
 * `static::getModel()::create($data)` koji bi upisao sirov plaintext u content_enc. organization_id
 * dolazi iz TenantContext, nikad sa forme.
 */
class CreateClinicalNote extends CreateRecord
{
    protected static string $resource = ClinicalNoteResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $patientIdentityId = $data['patient_identity_id'] ?? null;
        $authorProviderId = $data['author_provider_id'] ?? null;
        $noteType = $data['note_type'] ?? null;
        $content = $data['content'] ?? null;
        $encounterId = $data['encounter_id'] ?? null;

        try {
            return app(ClinicalNoteService::class)->draft(
                organizationId: (string) app(TenantContext::class)->id(),
                patientIdentityId: is_string($patientIdentityId) ? $patientIdentityId : '',
                authorProviderId: is_string($authorProviderId) ? $authorProviderId : '',
                noteType: is_string($noteType) ? $noteType : '',
                content: is_string($content) ? $content : '',
                encounterId: is_string($encounterId) && $encounterId !== '' ? $encounterId : null,
            );
        } catch (MissingClinicalEventMetadataException $e) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.kreiranje_odbijeno_nedostaju_obavezni_podaci_bil'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
