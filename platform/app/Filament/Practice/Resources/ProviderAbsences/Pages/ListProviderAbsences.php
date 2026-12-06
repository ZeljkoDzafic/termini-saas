<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderAbsences\Pages;

use App\Filament\Practice\Resources\ProviderAbsences\ProviderAbsenceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProviderAbsences extends ListRecords
{
    protected static string $resource = ProviderAbsenceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
