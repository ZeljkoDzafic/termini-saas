<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderProfiles\Pages;

use App\Filament\Practice\Resources\ProviderProfiles\ProviderProfileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProviderProfiles extends ListRecords
{
    protected static string $resource = ProviderProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
