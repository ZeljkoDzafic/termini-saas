<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Encounters\Pages;

use App\Filament\Practice\Resources\Encounters\EncounterResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * Read-only prikaz — ViewRecord::mount() autorizuje preko EncounterPolicy::view() (ne update()),
 * pa je dostupan i za signed/corrected susrete (namjerno, isto kao svaki drugi klinicki zapis:
 * potpisan zapis se i dalje smije citati, samo ne mijenjati — Ustav §4). "Uredi" dugme ovdje i
 * dalje postuje EncounterPolicy::update() (sakriveno/onemoguceno za signed/corrected).
 */
class ViewEncounter extends ViewRecord
{
    protected static string $resource = EncounterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
