<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClinicalNotes\Pages;

use App\Domain\Clinical\Record\ClinicalNoteService;
use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Domain\Clinical\Record\VersionedRecordService;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Filament\Practice\Resources\ClinicalNotes\ClinicalNoteResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ClinicalNote;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * Ustav §4: ClinicalNotePolicy::update() vec vraca false za status Signed/Corrected, pa Filament
 * odbija navigaciju na ovu stranicu prije nego sto se ijedan red ovog fajla izvrsi (EditRecord::
 * mount() -> abort_unless(canEdit(...), 403), provjereno u PracticeClinicalNoteResourceTest).
 * JEDINI nacin da se sadrzaj POTPISANE bilješke promijeni je Tables\ClinicalNotesTable "Ispravi"
 * akcija (ClinicalNoteService::correct(), novi red sa supersedes_id) — nikad ova stranica.
 *
 * `content_enc` (sifrovan bytea) se NIKAD ne salje na formu kao sirov ciphertext — dekriptuje se
 * ovdje u virtuelno 'content' polje (mutateFormDataBeforeFill) preko
 * ClinicalNoteService::decryptContent(), i ponovo sifruje pri snimanju preko
 * App\Domain\Clinical\Shared\EncryptedBinary prije nego sto dodje do
 * VersionedRecordService::update() — isto pravilo kao Schemas\ClinicalNoteForm klasni komentar.
 */
class EditClinicalNote extends EditRecord
{
    protected static string $resource = ClinicalNoteResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ClinicalNote $record */
        $record = $this->getRecord();

        unset($data['content_enc']);
        $data['content'] = app(ClinicalNoteService::class)->decryptContent($record) ?? '';

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ClinicalNote $record */
        $patientIdentityId = $data['patient_identity_id'] ?? null;
        $encounterId = $data['encounter_id'] ?? null;
        $authorProviderId = $data['author_provider_id'] ?? null;
        $noteType = $data['note_type'] ?? null;
        $content = $data['content'] ?? null;

        $attributes = [
            'patient_identity_id' => is_string($patientIdentityId) ? $patientIdentityId : $record->patient_identity_id,
            'encounter_id' => is_string($encounterId) && $encounterId !== '' ? $encounterId : null,
            'author_provider_id' => is_string($authorProviderId) && $authorProviderId !== '' ? $authorProviderId : $record->author_provider_id,
            'note_type' => is_string($noteType) ? $noteType : $record->note_type,
            'content_enc' => EncryptedBinary::encrypt(is_string($content) ? $content : ''),
        ];

        try {
            /** @var ClinicalNote $updated */
            $updated = app(VersionedRecordService::class)->update($record, $attributes, 'status');

            return $updated;
        } catch (SignedRecordImmutableException) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.izmjena_odbijena_biljeska_je_potpisana'))
                ->body(PracticeLang::t('practice.ui.potpisana_klinicka_biljeska_se_ne_mijenja_direkt'))
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
