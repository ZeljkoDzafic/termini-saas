<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationClosures\Pages;

use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\LocationClosures\LocationClosureResource;
use App\Filament\Practice\Resources\LocationClosures\Schemas\LocationClosureForm;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;

/**
 * Kreiranje ide preko regularnog Eloquent create-a — App\Domain\Availability\ClosureService
 * namjerno nema `create()` metodu (samo `blockingIntervalSet`/`publish`/`unpublish`, vidi klasni
 * komentar tog servisa), isti obrazac kao CreateLocationOpeningHour. Novo zatvaranje je uvijek
 * draft (`published` kolona ima DB default `false`, forma ga namjerno ne izlaže) — objava ide
 * isključivo kroz Tables\LocationClosuresTable "Objavi" akciju.
 *
 * `period_start`/`period_end` i `public_message_{jezik}` su virtuelna polja forme
 * (Schemas\LocationClosureForm) sastavljena ovdje u `period` (TimeRange) i `public_message` (jsonb).
 */
class CreateLocationClosure extends CreateRecord
{
    protected static string $resource = LocationClosureResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = app(TenantContext::class)->id();
        $data['created_by'] = app(CurrentUserContext::class)->id();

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
