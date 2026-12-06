<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\SponsoredCampaigns\Pages;

use App\Filament\Platform\Resources\SponsoredCampaigns\SponsoredCampaignResource;
use App\Models\SponsoredCampaign;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSponsoredCampaign extends EditRecord
{
    protected static string $resource = SponsoredCampaignResource::class;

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
        /** @var SponsoredCampaign $record */
        $record = $this->getRecord();
        $period = $record->period;

        $data['period_start'] = $period->start?->toIso8601String();
        $data['period_end'] = $period->end?->toIso8601String();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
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
