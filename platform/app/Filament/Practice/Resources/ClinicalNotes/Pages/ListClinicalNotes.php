<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClinicalNotes\Pages;

use App\Filament\Practice\Resources\ClinicalNotes\ClinicalNoteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClinicalNotes extends ListRecords
{
    protected static string $resource = ClinicalNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
