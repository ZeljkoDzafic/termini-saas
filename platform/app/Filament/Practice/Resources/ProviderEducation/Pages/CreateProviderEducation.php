<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEducation\Pages;

use App\Filament\Practice\Resources\ProviderEducation\ProviderEducationResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Nema `organization_id` da se popuni iz TenantContext-a — `provider_education` nema tu kolonu
 * (Provider je globalni identitet, vidi ProviderEducationResource klasni komentar). Tenant
 * izolacija je već primijenjena time što Schemas\ProviderEducationForm ograničava `provider_id`
 * Select samo na stomatologe angažovane u trenutnoj organizaciji — isti obrazac kao
 * CreateProviderLanguage.
 */
class CreateProviderEducation extends CreateRecord
{
    protected static string $resource = ProviderEducationResource::class;
}
