<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\EmergencyDutyShifts\Pages;

use App\Filament\Practice\Resources\EmergencyDutyShifts\EmergencyDutyShiftResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\EmergencyDutyShift;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Izmjena polja koja nisu published/publish-tranzicija (lokacija, termin, tip, telefon) ide preko
 * regularnog Eloquent update-a — DutyShiftService namjerno nema generičku "update" metodu, samo
 * create/publish/unpublish (vidi klasni komentar tog servisa). Ako izmjena termina IPAK sudari
 * objavljenu smjenu sa drugom objavljenom smjenom na istoj lokaciji, DB exclusion constraint
 * (SQLSTATE 23P01) puca ovdje isto kao u DutyShiftService::publish() — hvata se i prikazuje kao
 * notifikacija, ne kao nehvatan 500.
 */
class EditEmergencyDutyShift extends EditRecord
{
    protected static string $resource = EmergencyDutyShiftResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * `slot_start`/`slot_end` su virtuelna polja forme — nisu kolone na modelu (jedinstven
     * `tstzrange slot`), pa se ovdje popunjavaju iz TimeRange vrijednosnog objekta, a `slot` se
     * uklanja da Livewire ne mora serijalizovati taj objekat.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var TimeRange|null $slot */
        $slot = $data['slot'] ?? null;
        unset($data['slot']);

        $data['slot_start'] = $slot?->start?->toDateTimeString();
        $data['slot_end'] = $slot?->end?->toDateTimeString();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var EmergencyDutyShift $record */
        $locationId = $data['location_id'] ?? null;
        $slotStart = $data['slot_start'] ?? null;
        $slotEnd = $data['slot_end'] ?? null;
        $contactPhone = $data['contact_phone'] ?? null;

        $record->location_id = is_string($locationId) ? $locationId : $record->location_id;
        $record->slot = new TimeRange(
            CarbonImmutable::parse(is_string($slotStart) ? $slotStart : null),
            CarbonImmutable::parse(is_string($slotEnd) ? $slotEnd : null),
        );
        $record->walk_in_only = (bool) ($data['walk_in_only'] ?? $record->walk_in_only);
        $record->contact_phone = is_string($contactPhone) && $contactPhone !== '' ? $contactPhone : null;

        try {
            $record->save();
        } catch (QueryException $e) {
            if ($this->isExclusionViolation($e)) {
                Notification::make()
                    ->title(PracticeLang::t('practice.ui.smjena_se_preklapa_sa_vec_objavljenom_smjenom_na'))
                    ->body(PracticeLang::t('practice.ui.izmjena_termina_je_odbijena_rijesite_preklapanje'))
                    ->danger()
                    ->send();

                throw new Halt;
            }

            throw $e;
        }

        return $record;
    }

    private function isExclusionViolation(QueryException $e): bool
    {
        if ($e->getCode() === '23P01') {
            return true;
        }

        $errorInfo = $e->errorInfo ?? null;

        return is_array($errorInfo) && ($errorInfo[0] ?? null) === '23P01';
    }
}
