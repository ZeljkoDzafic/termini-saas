<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\InventoryItems\Pages;

use App\Filament\Practice\Resources\InventoryItems\InventoryItemResource;
use Filament\Resources\Pages\EditRecord;

class EditInventoryItem extends EditRecord
{
    protected static string $resource = InventoryItemResource::class;

    protected function getRedirectUrl(): string
    {
        return InventoryItemResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
