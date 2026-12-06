<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\InventoryItems\Pages;

use App\Filament\Practice\Resources\InventoryItems\InventoryItemResource;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateInventoryItem extends CreateRecord
{
    protected static string $resource = InventoryItemResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = app(TenantContext::class)->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return InventoryItemResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
