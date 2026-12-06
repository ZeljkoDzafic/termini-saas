<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderCredentials\Pages;

use App\Filament\Practice\Resources\ProviderCredentials\ProviderCredentialResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Nema `organization_id` da se popuni iz TenantContext-a — `provider_credentials` nema tu kolonu
 * (Provider je globalni identitet, vidi ProviderCredentialResource klasni komentar). Tenant
 * izolacija je već primijenjena time što Schemas\ProviderCredentialForm ograničava `provider_id`
 * Select samo na stomatologe angažovane u trenutnoj organizaciji — isti obrazac kao
 * CreateProviderLanguage.
 */
class CreateProviderCredential extends CreateRecord
{
    protected static string $resource = ProviderCredentialResource::class;
}
