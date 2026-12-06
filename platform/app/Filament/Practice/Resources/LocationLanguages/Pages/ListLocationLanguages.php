<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationLanguages\Pages;

use App\Filament\Practice\Resources\LocationLanguages\LocationLanguageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLocationLanguages extends ListRecords
{
    protected static string $resource = LocationLanguageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
