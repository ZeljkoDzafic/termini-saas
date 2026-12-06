<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationClosures\Pages;

use App\Filament\Practice\Resources\LocationClosures\LocationClosureResource;
use App\Filament\Practice\Resources\LocationClosures\Schemas\LocationClosureForm;
use App\Models\LocationClosure;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Izmjena polja koja nisu published/publish-tranzicija ide preko regularnog Eloquent update-a —
 * ClosureService namjerno nema generičku "update" metodu (vidi CreateLocationClosure). Objava i
 * dalje ide isključivo kroz Tables\LocationClosuresTable "Objavi" akciju, nikad odavde.
 *
 * `period_start`/`period_end` i `public_message_{jezik}` su virtuelna polja forme — nisu kolone
 * na modelu, pa se ovdje raspakuju iz `period`/`public_message` pri otvaranju forme
 * (mutateFormDataBeforeFill) i ponovo sastavljaju prije snimanja (mutateFormDataBeforeSave), isti
 * obrazac kao EditLocationOpeningHour.
 */
class EditLocationClosure extends EditRecord
{
    protected static string $resource = LocationClosureResource::class;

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
        /** @var LocationClosure $record */
        $record = $this->getRecord();
        $period = $record->period;

        unset($data['period']);
        $data['period_start'] = $period->start?->toDateTimeString();
        $data['period_end'] = $period->end?->toDateTimeString();

        $publicMessage = $record->public_message;
        unset($data['public_message']);

        foreach (array_keys(LocationClosureForm::languageLabels()) as $code) {
            $value = $publicMessage[$code] ?? null;
            $data["public_message_{$code}"] = is_string($value) ? $value : null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = $this->composePeriod($data);

        return $this->composePublicMessage($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function composePeriod(array $data): array
    {
        $start = $data['period_start'] ?? null;
        $end = $data['period_end'] ?? null;
        unset($data['period_start'], $data['period_end']);

        $data['period'] = new TimeRange(
            is_string($start) && $start !== '' ? CarbonImmutable::parse($start) : null,
            is_string($end) && $end !== '' ? CarbonImmutable::parse($end) : null,
        );

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function composePublicMessage(array $data): array
    {
        $message = [];

        foreach (array_keys(LocationClosureForm::languageLabels()) as $code) {
            $key = "public_message_{$code}";
            $value = $data[$key] ?? null;
            unset($data[$key]);

            if (is_string($value) && trim($value) !== '') {
                $message[$code] = $value;
            }
        }

        $data['public_message'] = $message;

        return $data;
    }
}
