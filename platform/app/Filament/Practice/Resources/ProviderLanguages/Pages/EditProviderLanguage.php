<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderLanguages\Pages;

use App\Filament\Practice\Resources\ProviderLanguages\ProviderLanguageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProviderLanguage extends EditRecord
{
    protected static string $resource = ProviderLanguageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
