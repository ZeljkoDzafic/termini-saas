<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderCredentials\Pages;

use App\Filament\Practice\Resources\ProviderCredentials\ProviderCredentialResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProviderCredentials extends ListRecords
{
    protected static string $resource = ProviderCredentialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
