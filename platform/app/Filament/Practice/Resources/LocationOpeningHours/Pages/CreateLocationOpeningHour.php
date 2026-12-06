<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationOpeningHours\Pages;

use App\Filament\Practice\Resources\LocationOpeningHours\LocationOpeningHourResource;
use App\Support\Database\Values\DateRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;

class CreateLocationOpeningHour extends CreateRecord
{
    protected static string $resource = LocationOpeningHourResource::class;

    /**
     * `organization_id` nije polje na formi (isti obrazac kao CreateLocation). `effective_from`/
     * `effective_to` su virtuelna polja (vidi Schemas\LocationOpeningHourForm) koja se ovdje
     * sastavljaju u jedinstvenu `effective_range` kolonu (App\Support\Database\Values\DateRange).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = app(TenantContext::class)->id();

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
