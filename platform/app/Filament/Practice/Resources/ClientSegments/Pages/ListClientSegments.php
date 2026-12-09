<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientSegments\Pages;

use App\Filament\Practice\Resources\ClientSegments\ClientSegmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClientSegments extends ListRecords
{
    protected static string $resource = ClientSegmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
