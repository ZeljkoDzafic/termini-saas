<?php

namespace App\Filament\Resources\LocationOpeningHours\Pages;

use App\Filament\Resources\LocationOpeningHours\LocationOpeningHourResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLocationOpeningHour extends EditRecord
{
    protected static string $resource = LocationOpeningHourResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
