<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderLanguages\Pages;

use App\Filament\Practice\Resources\ProviderLanguages\ProviderLanguageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProviderLanguages extends ListRecords
{
    protected static string $resource = ProviderLanguageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
