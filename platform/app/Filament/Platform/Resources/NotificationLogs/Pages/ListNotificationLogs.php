<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\NotificationLogs\Pages;

use App\Filament\Platform\Resources\NotificationLogs\NotificationLogResource;
use Filament\Resources\Pages\ListRecords;

class ListNotificationLogs extends ListRecords
{
    protected static string $resource = NotificationLogResource::class;
}
