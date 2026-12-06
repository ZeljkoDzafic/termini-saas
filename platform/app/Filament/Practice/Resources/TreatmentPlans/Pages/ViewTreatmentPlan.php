<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentPlans\Pages;

use App\Filament\Practice\Resources\TreatmentPlans\Tables\TreatmentPlansTable;
use App\Filament\Practice\Resources\TreatmentPlans\TreatmentPlanResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * tasks.md T206. Tranzicione akcije i "Revidiraj" su iste instance kao u
 * Tables\TreatmentPlansTable (dijeljene preko public static metoda) — nema duplirane logike
 * prelaska stanja između tabele i stranice prikaza.
 */
class ViewTreatmentPlan extends ViewRecord
{
    protected static string $resource = TreatmentPlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            ...TreatmentPlansTable::transitionActions(),
            TreatmentPlansTable::reviseAction(),
        ];
    }
}
