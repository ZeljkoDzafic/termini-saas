<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Domain\Billing\Exceptions\UnsupportedFiscalJurisdictionException;
use App\Domain\Billing\Fiscalization\FiscalJurisdictionResolver;
use App\Enums\FiscalJurisdiction;
use App\Models\FiscalSetting;
use App\Models\Invoice;
use App\Models\Organization;
use App\Support\Fiscal\FiscalOperatingMode;

/**
 * Odlucuje ide li faktura kroz OFS outbox ili ostaje na postojecem toku (external_device / legacy).
 * Outbox se koristi samo kad: organizacija je u RS (ba-srp), ima postavke sa modom optional ili
 * required i jurisdikcija postavki odgovara jurisdikciji organizacije. Platformski prekidac
 * (`fiscalization.jurisdictions.ba-srp.enabled`) NE mijenja rutiranje nego iskljucivo slanje.
 */
final class FiscalRouting
{
    public function __construct(private readonly FiscalJurisdictionResolver $resolver) {}

    public static function globallyEnabled(): bool
    {
        return (bool) config('fiscalization.jurisdictions.ba-srp.enabled', false);
    }

    public function settingFor(Invoice $invoice): ?FiscalSetting
    {
        // Avans (depozit, bon, paket) nije pokriven OFS paketom: ostaje na postojecem, fail-closed toku [PROVJERA].
        if (FiscalAdvanceGuard::carriesAdvance($invoice)) {
            return null;
        }

        return $this->settingForOrganization($invoice->organization_id);
    }

    public function settingForOrganization(string $organizationId): ?FiscalSetting
    {
        $setting = FiscalSetting::withoutTenantScope()->where('organization_id', $organizationId)->first();

        if (! $setting instanceof FiscalSetting || ! $setting->mode->isActive()) {
            return null;
        }

        $organization = Organization::query()->whereKey($organizationId)->first();

        if (! $organization instanceof Organization) {
            return null;
        }

        try {
            $jurisdiction = $this->resolver->resolve($organization);
        } catch (UnsupportedFiscalJurisdictionException) {
            return null;
        }

        return $jurisdiction === FiscalJurisdiction::BosniaSrpska && $setting->jurisdiction === $jurisdiction->value
            ? $setting
            : null;
    }

    /** Probni rad uvijek ima semantiku optional: probni racun nije fiskalni promet. */
    public static function effectiveMode(FiscalSetting $setting): FiscalOperatingMode
    {
        return $setting->training_mode ? FiscalOperatingMode::Optional : $setting->mode;
    }

    public static function trainingAllowed(): bool
    {
        return ! app()->isProduction() || (bool) config('fiscalization.jurisdictions.ba-srp.allow_training_in_production', false);
    }
}
