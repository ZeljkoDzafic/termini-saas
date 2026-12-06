<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\EmergencyDutyShifts\Pages;

use App\Domain\Emergency\DutyShiftService;
use App\Filament\Practice\Resources\EmergencyDutyShifts\EmergencyDutyShiftResource;
use App\Models\Location;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Kreiranje IDE ISKLJUČIVO kroz DutyShiftService::create() (uvijek draft — published=false po
 * default-u servisa), nikad kroz Filament-ov podrazumijevani `static::getModel()::create($data)` —
 * vidi App\Domain\Emergency\DutyShiftService klasni komentar. `slot_start`/`slot_end` su virtuelna
 * polja forme (App\Filament\...\Schemas\EmergencyDutyShiftForm) sastavljena ovdje u TimeRange.
 */
class CreateEmergencyDutyShift extends CreateRecord
{
    protected static string $resource = EmergencyDutyShiftResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var Location $location */
        $location = Location::query()->findOrFail($data['location_id']);

        $slotStart = $data['slot_start'] ?? null;
        $slotEnd = $data['slot_end'] ?? null;
        $contactPhone = $data['contact_phone'] ?? null;

        $slot = new TimeRange(
            CarbonImmutable::parse(is_string($slotStart) ? $slotStart : null),
            CarbonImmutable::parse(is_string($slotEnd) ? $slotEnd : null),
        );

        return app(DutyShiftService::class)->create(
            location: $location,
            slot: $slot,
            walkInOnly: (bool) ($data['walk_in_only'] ?? true),
            contactPhone: is_string($contactPhone) && $contactPhone !== '' ? $contactPhone : null,
        );
    }
}
