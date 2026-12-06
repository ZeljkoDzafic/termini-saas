<?php

namespace App\Filament\Resources\BookingEvents\Pages;

use App\Filament\Resources\BookingEvents\BookingEventResource;
use Filament\Resources\Pages\ListRecords;

class ListBookingEvents extends ListRecords
{
    protected static string $resource = BookingEventResource::class;
}
