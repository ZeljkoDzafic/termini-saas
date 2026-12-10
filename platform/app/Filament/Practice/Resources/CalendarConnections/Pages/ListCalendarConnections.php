<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\CalendarConnections\Pages;

use App\Filament\Practice\Resources\CalendarConnections\CalendarConnectionResource;
use Filament\Resources\Pages\ListRecords;

class ListCalendarConnections extends ListRecords
{
    protected static string $resource = CalendarConnectionResource::class;

    protected function getHeaderActions(): array
    {
        return [CalendarConnectionResource::connectAction()];
    }
}
