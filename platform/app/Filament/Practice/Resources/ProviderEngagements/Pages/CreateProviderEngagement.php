<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEngagements\Pages;

use App\Filament\Practice\Resources\ProviderEngagements\ProviderEngagementResource;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateProviderEngagement extends CreateRecord
{
    protected static string $resource = ProviderEngagementResource::class;

    /**
     * `organization_id` nije polje na formi (vidi Schemas\ProviderEngagementForm) — uvijek se
     * puni iz aktivnog tenant konteksta, isti obrazac kao Locations\Pages\CreateLocation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = app(TenantContext::class)->id();

        return $data;
    }
}
