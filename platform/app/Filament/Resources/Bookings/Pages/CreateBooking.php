<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Domain\Scheduling\BookingService;
use App\Filament\Resources\Bookings\BookingResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBooking extends CreateRecord
{
    protected static string $resource = BookingResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var BookingService $service */
        $service = app(BookingService::class);
        $data['created_by'] = auth()->id();
        $data['source'] = $data['source'] ?? 'admin';

        return $service->create($data, auth()->id());
    }
}
