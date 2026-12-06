<?php
namespace App\Filament\Resources\WaitlistEntries\Pages;
use App\Filament\Resources\WaitlistEntries\WaitlistEntryResource;
use Filament\Resources\Pages\CreateRecord;
class CreateWaitlistEntry extends CreateRecord {
 protected static string $resource = WaitlistEntryResource::class;
 protected function mutateFormDataBeforeCreate(array $data): array { $data['organization_id']=$data['organization_id'] ?? auth()->user()?->current_organization_id; return $data; }
}
