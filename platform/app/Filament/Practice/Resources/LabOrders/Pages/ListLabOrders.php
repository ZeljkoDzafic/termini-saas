<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LabOrders\Pages;

use App\Filament\Practice\Resources\LabOrders\LabOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLabOrders extends ListRecords
{
    protected static string $resource = LabOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
