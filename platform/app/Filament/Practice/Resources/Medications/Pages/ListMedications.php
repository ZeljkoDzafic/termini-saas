<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Medications\Pages;

use App\Filament\Practice\Resources\Medications\MedicationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMedications extends ListRecords
{
    protected static string $resource = MedicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
