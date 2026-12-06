<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Procedures\Pages;

use App\Filament\Practice\Resources\Procedures\ProcedureResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProcedures extends ListRecords
{
    protected static string $resource = ProcedureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
