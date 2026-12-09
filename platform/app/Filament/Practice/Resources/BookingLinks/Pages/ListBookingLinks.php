<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\BookingLinks\Pages;

use App\Filament\Practice\Resources\BookingLinks\BookingLinkResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBookingLinks extends ListRecords
{
    protected static string $resource = BookingLinkResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
