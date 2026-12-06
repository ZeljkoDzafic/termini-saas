<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LabOrders\Pages;

use App\Filament\Practice\Resources\LabOrders\LabOrderResource;
use App\Models\LabOrder;
use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateLabOrder extends CreateRecord
{
    protected static string $resource = LabOrderResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $org = (string) app(TenantContext::class)->id();

        return LabOrder::query()->create([
            ...array_intersect_key($data, array_flip(['patient_identity_id', 'provider_id', 'lab_name', 'lab_contact', 'work_type', 'teeth', 'shade', 'instructions', 'due_date'])),
            'organization_id' => $org,
            'currency' => Organization::query()->find($org)->default_currency ?? 'BAM',
            'status' => 'sent',
            'created_by_user_id' => Auth::id(),
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return LabOrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
