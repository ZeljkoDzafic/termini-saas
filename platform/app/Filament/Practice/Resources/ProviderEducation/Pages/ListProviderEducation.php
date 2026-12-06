<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEducation\Pages;

use App\Filament\Practice\Resources\ProviderEducation\ProviderEducationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProviderEducation extends ListRecords
{
    protected static string $resource = ProviderEducationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
