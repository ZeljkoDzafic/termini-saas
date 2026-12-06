<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Procedures\Pages;

use App\Filament\Practice\Resources\Procedures\ProcedureResource;
use App\Filament\Practice\Resources\Procedures\Tables\ProceduresTable;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * tasks.md T206. Tranzicione akcije su iste instance kao u Tables\ProceduresTable (dijeljene
 * preko public static metoda) — nema duplirane logike prelaska stanja.
 */
class ViewProcedure extends ViewRecord
{
    protected static string $resource = ProcedureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            ...ProceduresTable::transitionActions(),
        ];
    }
}
