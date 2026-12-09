<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\BookingLinks\Pages;

use App\Domain\BookingChannels\BookingLinkService;
use App\Filament\Practice\Resources\BookingLinks\BookingLinkResource;
use App\Models\Location;
use App\Models\Service;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBookingLink extends CreateRecord
{
    protected static string $resource = BookingLinkResource::class;

    /**
     * Kod i organizaciju dodjeljuje servis (nikad forma): Ustav §3, osoblje ne bira tenant.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $location = Location::query()->whereKey($data['location_id'])->firstOrFail();
        $service = is_string($data['service_id'] ?? null) && $data['service_id'] !== '' ? Service::query()->whereKey($data['service_id'])->firstOrFail() : null;
        $str = static fn (mixed $v): ?string => is_string($v) && $v !== '' ? $v : null;

        $link = app(BookingLinkService::class)->create(
            $location,
            $service,
            is_string($data['label'] ?? null) ? $data['label'] : '',
            ['source' => $str($data['utm_source'] ?? null), 'medium' => $str($data['utm_medium'] ?? null), 'campaign' => $str($data['utm_campaign'] ?? null)],
            auth()->id() !== null ? (string) auth()->id() : null,
        );

        if (($data['active'] ?? true) === false) {
            $link->forceFill(['active' => false])->save();
        }

        return $link;
    }
}
