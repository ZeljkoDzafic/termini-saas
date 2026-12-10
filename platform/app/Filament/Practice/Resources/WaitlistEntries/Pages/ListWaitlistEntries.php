<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\WaitlistEntries\Pages;

use App\Filament\Practice\Resources\WaitlistEntries\WaitlistEntryResource;
use Filament\Resources\Pages\ListRecords;

class ListWaitlistEntries extends ListRecords
{
    protected static string $resource = WaitlistEntryResource::class;
}
