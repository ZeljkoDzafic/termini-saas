<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\CommissionRules\Pages;

use App\Filament\Practice\Resources\CommissionRules\CommissionRuleResource;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateCommissionRule extends CreateRecord
{
    protected static string $resource = CommissionRuleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = app(TenantContext::class)->id();

        return $data;
    }
}
