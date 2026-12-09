<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\BookingLinks\Pages;

use App\Filament\Practice\Resources\BookingLinks\BookingLinkResource;
use Filament\Resources\Pages\EditRecord;

class EditBookingLink extends EditRecord
{
    protected static string $resource = BookingLinkResource::class;
}
