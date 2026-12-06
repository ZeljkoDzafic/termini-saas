<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderAbsences\Pages;

use App\Filament\Practice\Resources\ProviderAbsences\ProviderAbsenceResource;
use App\Models\ProviderAbsence;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Izmjena ide preko regularnog Eloquent update-a — App\Domain\Availability\AbsenceService
 * namjerno nema generičku "update" metodu (samo `createWithinEngagement()`, koje skraćivanje na
 * kraj angažmana primjenjuje isključivo pri kreiranju), isti obrazac kao EditLocationClosure/
 * EditLocationOpeningHour. `provider_engagement_id` je skriveno na formi (vidi
 * Schemas\ProviderAbsenceForm) jer ProviderAbsence nema `engagement_id` kolonu — angažman kroz
 * koji je odsustvo upisano se ne može naknadno mijenjati niti prikazati.
 *
 * `slot_start`/`slot_end` su virtuelna polja forme — nisu kolone na modelu (jedinstven `tstzrange`
 * slot) — raspakuju se ovdje iz `slot` pri otvaranju forme i ponovo sastavljaju prije snimanja.
 */
class EditProviderAbsence extends EditRecord
{
    protected static string $resource = ProviderAbsenceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ProviderAbsence $record */
        $record = $this->getRecord();
        $slot = $record->slot;

        unset($data['slot']);
        $data['slot_start'] = $slot->start?->toDateTimeString();
        $data['slot_end'] = $slot->end?->toDateTimeString();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $start = $data['slot_start'] ?? null;
        $end = $data['slot_end'] ?? null;
        unset($data['slot_start'], $data['slot_end']);

        $data['slot'] = new TimeRange(
            is_string($start) && $start !== '' ? CarbonImmutable::parse($start) : null,
            is_string($end) && $end !== '' ? CarbonImmutable::parse($end) : null,
        );

        return $data;
    }
}
