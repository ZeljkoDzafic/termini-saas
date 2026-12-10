<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use App\Domain\Billing\Exceptions\UnsupportedFiscalJurisdictionException;
use App\Domain\Billing\Fiscalization\FiscalJurisdictionResolver;
use App\Models\Organization;
use App\Support\Tenancy\TenantContext;

/**
 * Trajna obavijest na stranicama naplate (port iz dental-saas): dok integracija fiskalizacije za jurisdikciju
 * biznisa nije ukljucena (config/fiscalization.php `enabled=false`) ili je jurisdikcija nepodrzana, NadjiTermin NIJE
 * ovjeren fiskalni sistem. Ovo samo informise: ne dira fiskalizaciju (ostaje fail-closed) niti racun.
 * Nije pravna tvrdnja o obavezama biznisa; to potvrdjuje poreski savjetnik.
 */
final class FiscalNotice
{
    public static function visible(): bool
    {
        $organizationId = app(TenantContext::class)->id();

        if ($organizationId === null) {
            return false;
        }

        $organization = Organization::query()->whereKey($organizationId)->first();

        if (! $organization instanceof Organization) {
            return false;
        }

        try {
            $jurisdiction = app(FiscalJurisdictionResolver::class)->resolve($organization);
        } catch (UnsupportedFiscalJurisdictionException) {
            return true;
        }

        return ! (bool) config('fiscalization.jurisdictions.'.$jurisdiction->value.'.enabled', false);
    }

    public static function render(): string
    {
        return self::visible() ? view('filament.practice.invoices.fiscal-notice')->render() : '';
    }
}
