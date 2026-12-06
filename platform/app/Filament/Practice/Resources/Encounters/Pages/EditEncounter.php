<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Encounters\Pages;

use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Domain\Clinical\Record\VersionedRecordService;
use App\Filament\Practice\Resources\Encounters\EncounterResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Encounter;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * Ustav §4: EncounterPolicy::update() vec vraca false za status Signed/Corrected, pa Filament
 * odbija navigaciju na ovu stranicu prije nego sto se ijedan red ovog fajla izvrsi (EditRecord::
 * mount() -> abort_unless(canEdit(...), 403), provjereno u PracticeEncounterResourceTest). Izmjena
 * ovdje SVEJEDNO ide preko App\Domain\Clinical\Record\VersionedRecordService::update() — ne preko
 * `$record->update($data)` direktno — kao dodatna linija odbrane (npr. ako zapis postane signed
 * IZMEDJU ucitavanja forme i submit-a), isti obrazac kao Medications\Pages\EditMedication.
 * `status`/`signed_at`/`organization_id` namjerno nisu polja na formi.
 */
class EditEncounter extends EditRecord
{
    protected static string $resource = EncounterResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Encounter $record */
        $patientIdentityId = $data['patient_identity_id'] ?? null;
        $providerId = $data['provider_id'] ?? null;
        $locationId = $data['location_id'] ?? null;
        $startedAt = $data['started_at'] ?? null;
        $endedAt = $data['ended_at'] ?? null;

        $attributes = [
            'patient_identity_id' => is_string($patientIdentityId) ? $patientIdentityId : $record->patient_identity_id,
            'provider_id' => is_string($providerId) ? $providerId : $record->provider_id,
            'location_id' => is_string($locationId) && $locationId !== '' ? $locationId : null,
            'started_at' => is_string($startedAt) && $startedAt !== '' ? CarbonImmutable::parse($startedAt) : $record->started_at,
            'ended_at' => is_string($endedAt) && $endedAt !== '' ? CarbonImmutable::parse($endedAt) : null,
        ];

        try {
            /** @var Encounter $updated */
            $updated = app(VersionedRecordService::class)->update($record, $attributes, 'status');

            return $updated;
        } catch (SignedRecordImmutableException) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.izmjena_odbijena_susret_je_potpisan'))
                ->body(PracticeLang::t('practice.ui.potpisan_klinicki_susret_se_ne_mijenja_direktno'))
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
