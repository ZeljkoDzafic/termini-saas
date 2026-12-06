<?php

namespace App\Filament\Resources\StaffProfiles\Pages;

use App\Filament\Resources\StaffProfiles\StaffProfileResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStaffProfile extends CreateRecord
{
    protected static string $resource = StaffProfileResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = $data['organization_id'] ?? auth()->user()?->current_organization_id;

        return $data;
    }
}
