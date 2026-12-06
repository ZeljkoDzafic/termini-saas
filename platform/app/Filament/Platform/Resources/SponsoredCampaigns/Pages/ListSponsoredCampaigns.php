<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\SponsoredCampaigns\Pages;

use App\Filament\Platform\Resources\SponsoredCampaigns\SponsoredCampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSponsoredCampaigns extends ListRecords
{
    protected static string $resource = SponsoredCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
