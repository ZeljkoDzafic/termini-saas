<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\SponsoredCampaigns\Pages;

use App\Filament\Platform\Resources\SponsoredCampaigns\SponsoredCampaignResource;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;

class CreateSponsoredCampaign extends CreateRecord
{
    protected static string $resource = SponsoredCampaignResource::class;

    /**
     * `period_start`/`period_end` su virtuelna polja (vidi Schemas\SponsoredCampaignForm) koja se
     * ovdje sastavljaju u jedinstvenu `period` kolonu (tstzrange, App\Support\Database\Values\TimeRange).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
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
}
