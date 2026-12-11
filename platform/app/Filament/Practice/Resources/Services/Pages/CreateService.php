<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Services\Pages;

use App\Domain\Availability\PhasePlan;
use App\Filament\Practice\Resources\Services\ServiceResource;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateService extends CreateRecord
{
    protected static string $resource = ServiceResource::class;

    /**
     * `organization_id` nije polje na formi (vidi Schemas\ServiceForm) — uvijek se puni iz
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

    protected function afterCreate(): void
    {
        // Usluga sa fazama: ukupno trajanje je zbir faza (T-0001 korak 3).
        $record = $this->getRecord();

        if ($record instanceof Service) {
            PhasePlan::syncServiceDuration($record);
        }
    }
}
