<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationOpeningHours\Pages;

use App\Filament\Practice\Resources\LocationOpeningHours\LocationOpeningHourResource;
use App\Models\LocationOpeningHour;
use App\Support\Database\Values\DateRange;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLocationOpeningHour extends EditRecord
{
    protected static string $resource = LocationOpeningHourResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * Puni virtuelna `effective_from`/`effective_to` polja forme iz `effective_range` kolone
     * kad se stranica za izmjenu otvori (suprotan smjer od mutateFormDataBeforeSave ispod).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var LocationOpeningHour $record */
        $record = $this->getRecord();
        $range = $record->effective_range;

        $data['effective_from'] = $range->start?->toDateString();
        $data['effective_to'] = $range->end?->toDateString();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $from = $data['effective_from'] ?? null;
        $to = $data['effective_to'] ?? null;
        unset($data['effective_from'], $data['effective_to']);

        $data['effective_range'] = new DateRange(
            is_string($from) && $from !== '' ? CarbonImmutable::parse($from) : null,
            is_string($to) && $to !== '' ? CarbonImmutable::parse($to) : null,
        );

        return $data;
    }
}
