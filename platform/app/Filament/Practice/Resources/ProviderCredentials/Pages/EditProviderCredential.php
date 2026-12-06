<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderCredentials\Pages;

use App\Filament\Practice\Resources\ProviderCredentials\ProviderCredentialResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProviderCredential extends EditRecord
{
    protected static string $resource = ProviderCredentialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
