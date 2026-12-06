<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEngagements\Pages;

use App\Filament\Practice\Resources\ProviderEngagements\ProviderEngagementResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProviderEngagements extends ListRecords
{
    protected static string $resource = ProviderEngagementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
