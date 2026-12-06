<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClinicalNotes\Pages;

use App\Domain\Clinical\Record\ClinicalNoteService;
use App\Filament\Practice\Resources\ClinicalNotes\ClinicalNoteResource;
use App\Models\ClinicalNote;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * Read-only prikaz — ViewRecord::mount() autorizuje preko ClinicalNotePolicy::view() (ne
 * update()), pa je dostupan i za signed/corrected bilješke (potpisan zapis se i dalje smije
 * citati, samo ne mijenjati — Ustav §4). `content_enc` se NIKAD ne salje na formu kao sirov
 * ciphertext — dekriptuje se ovdje u virtuelno 'content' polje, isto pravilo kao
 * Pages\EditClinicalNote::mutateFormDataBeforeFill. "Uredi" dugme i dalje postuje
 * ClinicalNotePolicy::update() (sakriveno/onemoguceno za signed/corrected).
 */
class ViewClinicalNote extends ViewRecord
{
    protected static string $resource = ClinicalNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }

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
}
