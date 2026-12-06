<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderProfiles\Pages;

use App\Filament\Practice\Resources\ProviderProfiles\ProviderProfileResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Nema mutateFormDataBeforeCreate override — za razliku od tenant-owned resursa (Locations,
 * ProviderEngagements), ProviderProfile nema organization_id da se puni iz TenantContext.
 * `provider_id` (primarni ključ) dolazi direktno sa forme (Schemas\ProviderProfileForm), Select
 * je već ograničen na stomatologe sa aktivnim angažmanom u trenutnoj organizaciji koji još nemaju
 * profil.
 */
class CreateProviderProfile extends CreateRecord
{
    protected static string $resource = ProviderProfileResource::class;
}
