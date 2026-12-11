<?php

namespace App\Filament\Practice\Resources\Services\Pages;

use App\Domain\Availability\PhasePlan;
use App\Filament\Practice\Resources\Services\ServiceResource;
use App\Models\Service;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditService extends EditRecord
{
    protected static string $resource = ServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        // Usluga sa fazama: ukupno trajanje je zbir faza (T-0001 korak 3).
        $record = $this->getRecord();

        if ($record instanceof Service) {
            PhasePlan::syncServiceDuration($record);
        }
    }
}
