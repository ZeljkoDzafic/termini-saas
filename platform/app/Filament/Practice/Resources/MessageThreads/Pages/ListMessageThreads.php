<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\MessageThreads\Pages;

use App\Filament\Practice\Resources\MessageThreads\MessageThreadResource;
use Filament\Resources\Pages\ListRecords;

class ListMessageThreads extends ListRecords
{
    protected static string $resource = MessageThreadResource::class;
}
