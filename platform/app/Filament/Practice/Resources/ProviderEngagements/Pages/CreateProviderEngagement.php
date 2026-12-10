<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEngagements\Pages;

use App\Enums\PlanLimit;
use App\Filament\Practice\Resources\ProviderEngagements\ProviderEngagementResource;
use App\Filament\Practice\Support\GuardsPlanLimit;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateProviderEngagement extends CreateRecord
{
    use GuardsPlanLimit;

    protected static string $resource = ProviderEngagementResource::class;

    /** P2-03: broj clanova tima ogranicava plan; jasna poruka umjesto greske pri snimanju. */
    protected function beforeCreate(): void
    {
        $providerId = $this->data['provider_id'] ?? null;

        $this->guardPlanLimit(PlanLimit::Staff, is_string($providerId) ? $providerId : null);
    }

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
