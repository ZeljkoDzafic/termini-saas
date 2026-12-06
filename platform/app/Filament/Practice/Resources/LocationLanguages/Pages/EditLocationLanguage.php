<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationLanguages\Pages;

use App\Filament\Practice\Resources\LocationLanguages\LocationLanguageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLocationLanguage extends EditRecord
{
    protected static string $resource = LocationLanguageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
