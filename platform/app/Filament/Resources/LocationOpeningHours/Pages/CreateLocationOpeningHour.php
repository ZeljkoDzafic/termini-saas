<?php

namespace App\Filament\Resources\LocationOpeningHours\Pages;

use App\Filament\Resources\LocationOpeningHours\LocationOpeningHourResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLocationOpeningHour extends CreateRecord
{
    protected static string $resource = LocationOpeningHourResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = $data['organization_id'] ?? auth()->user()?->current_organization_id;

        return $data;
    }
}
