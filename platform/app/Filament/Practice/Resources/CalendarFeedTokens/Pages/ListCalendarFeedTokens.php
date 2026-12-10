<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\CalendarFeedTokens\Pages;

use App\Filament\Practice\Resources\CalendarFeedTokens\CalendarFeedTokenResource;
use Filament\Resources\Pages\ListRecords;

class ListCalendarFeedTokens extends ListRecords
{
    protected static string $resource = CalendarFeedTokenResource::class;

    protected function getHeaderActions(): array
    {
        return [CalendarFeedTokenResource::issueAction()];
    }
}
