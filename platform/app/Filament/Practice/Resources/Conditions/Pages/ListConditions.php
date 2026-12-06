<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Conditions\Pages;

use App\Filament\Practice\Resources\Conditions\ConditionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListConditions extends ListRecords
{
    protected static string $resource = ConditionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
