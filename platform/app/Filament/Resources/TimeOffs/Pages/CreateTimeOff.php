<?php
namespace App\Filament\Resources\TimeOffs\Pages;
use App\Filament\Resources\TimeOffs\TimeOffResource;
use Filament\Resources\Pages\CreateRecord;
class CreateTimeOff extends CreateRecord {
 protected static string $resource = TimeOffResource::class;
 protected function mutateFormDataBeforeCreate(array $data): array { $data['organization_id']=$data['organization_id'] ?? auth()->user()?->current_organization_id; $data['created_by']=auth()->id(); return $data; }
}
