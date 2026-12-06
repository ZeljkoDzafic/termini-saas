<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentConsents\Pages;

use App\Filament\Practice\Resources\TreatmentConsents\TreatmentConsentResource;
use App\Models\TreatmentConsent;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateTreatmentConsent extends CreateRecord
{
    protected static string $resource = TreatmentConsentResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return TreatmentConsent::query()->create([
            'organization_id' => (string) app(TenantContext::class)->id(),
            'patient_identity_id' => $data['patient_identity_id'] ?? null,
            'provider_id' => $data['provider_id'] ?? null,
            'template_key' => $data['template_key'] ?? 'general',
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'status' => 'pending',
            'created_by_user_id' => Auth::id(),
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return TreatmentConsentResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
