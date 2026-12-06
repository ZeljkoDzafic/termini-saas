<?php
namespace App\Filament\Resources\StaffSchedules\Pages;
use App\Filament\Resources\StaffSchedules\StaffScheduleResource;
use Filament\Resources\Pages\CreateRecord;
class CreateStaffSchedule extends CreateRecord {
 protected static string $resource = StaffScheduleResource::class;
 protected function mutateFormDataBeforeCreate(array $data): array { $data['organization_id']=$data['organization_id'] ?? auth()->user()?->current_organization_id; return $data; }
}
