<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\EmergencyDutyShifts\Pages;

use App\Filament\Practice\Resources\EmergencyDutyShifts\EmergencyDutyShiftResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEmergencyDutyShifts extends ListRecords
{
    protected static string $resource = EmergencyDutyShiftResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
