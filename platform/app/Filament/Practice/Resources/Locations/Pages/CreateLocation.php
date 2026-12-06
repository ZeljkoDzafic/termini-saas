<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Locations\Pages;

use App\Filament\Practice\Resources\Locations\LocationResource;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateLocation extends CreateRecord
{
    protected static string $resource = LocationResource::class;

    /**
     * `organization_id` nije polje na formi (vidi Schemas\LocationForm) — uvijek se puni iz
     * aktivnog tenant konteksta koji je ResolveTenant middleware već postavio prije nego je
     * ova stranica uopšte renderovana (Ustav §3: nikad iz inputa klijenta).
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
