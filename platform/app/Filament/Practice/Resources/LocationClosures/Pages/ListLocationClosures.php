<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationClosures\Pages;

use App\Filament\Practice\Resources\LocationClosures\LocationClosureResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLocationClosures extends ListRecords
{
    protected static string $resource = LocationClosureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
