<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Locations\Pages;

use App\Enums\PlanLimit;
use App\Filament\Practice\Resources\Locations\LocationResource;
use App\Filament\Practice\Support\GuardsPlanLimit;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateLocation extends CreateRecord
{
    use GuardsPlanLimit;

    protected static string $resource = LocationResource::class;

    /** P2-03: broj lokacija ogranicava plan; jasna poruka umjesto greske pri snimanju. */
    protected function beforeCreate(): void
    {
        $this->guardPlanLimit(PlanLimit::Locations);
    }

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
