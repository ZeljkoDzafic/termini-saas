<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEducation\Pages;

use App\Filament\Practice\Resources\ProviderEducation\ProviderEducationResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProviderEducation extends EditRecord
{
    protected static string $resource = ProviderEducationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
