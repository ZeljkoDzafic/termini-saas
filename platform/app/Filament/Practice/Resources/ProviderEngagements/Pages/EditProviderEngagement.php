<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEngagements\Pages;

use App\Filament\Practice\Resources\ProviderEngagements\ProviderEngagementResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProviderEngagement extends EditRecord
{
    protected static string $resource = ProviderEngagementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
