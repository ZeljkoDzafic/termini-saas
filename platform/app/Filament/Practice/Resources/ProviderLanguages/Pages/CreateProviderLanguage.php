<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderLanguages\Pages;

use App\Filament\Practice\Resources\ProviderLanguages\ProviderLanguageResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Za razliku od CreateLocationLanguage, ovdje NEMA `organization_id` da se popuni iz
 * TenantContext-a — `provider_languages` nema tu kolonu (Provider je globalni identitet, vidi
 * ProviderLanguageResource klasni komentar). Tenant izolacija je već primijenjena time što
 * Schemas\ProviderLanguageForm ograničava `provider_id` Select samo na stomatologe angažovane u
 * trenutnoj organizaciji.
 */
class CreateProviderLanguage extends CreateRecord
{
    protected static string $resource = ProviderLanguageResource::class;
}
