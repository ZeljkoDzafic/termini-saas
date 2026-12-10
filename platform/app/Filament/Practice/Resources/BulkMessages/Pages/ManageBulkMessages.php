<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\BulkMessages\Pages;

use App\Filament\Practice\Resources\BulkMessages\BulkMessageResource;
use Filament\Resources\Pages\ManageRecords;

class ManageBulkMessages extends ManageRecords
{
    protected static string $resource = BulkMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [BulkMessageResource::createAction()];
    }
}
