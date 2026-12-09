<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Models\CrmSettings;
use Illuminate\Support\Str;

/**
 * Postavke CRM-a po biznisu. Red nastaje pri prvom citanju sa DB default vrijednostima (lojalnost i
 * cestitke iskljuceni, bez automatske blokade) — nista se ne ukljucuje samo od sebe.
 */
final class CrmSettingsRepository
{
    public function forOrganization(string $organizationId): CrmSettings
    {
        $settings = CrmSettings::query()->where('organization_id', $organizationId)->first();

        if ($settings instanceof CrmSettings) {
            return $settings;
        }

        CrmSettings::query()->insert(['id' => (string) Str::uuid(), 'organization_id' => $organizationId]);

        return CrmSettings::query()->where('organization_id', $organizationId)->firstOrFail();
    }
}
