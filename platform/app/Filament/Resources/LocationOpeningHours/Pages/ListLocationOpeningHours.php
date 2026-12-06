<?php

namespace App\Filament\Resources\LocationOpeningHours\Pages;

use App\Filament\Resources\LocationOpeningHours\LocationOpeningHourResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLocationOpeningHours extends ListRecords
{
    protected static string $resource = LocationOpeningHourResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
