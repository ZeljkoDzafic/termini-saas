<?php

namespace App\Support\Geo;

use App\Support\Geo\Models\GeoCity;

/**
 * Derives the Bosnia and Herzegovina entity (and the fiscal jurisdiction that follows from it) from a city.
 * Fiscal jurisdiction in BiH is entity based, not country based.
 */
final class BosniaEntity
{
    public const SRPSKA = 'srp';

    public const FBIH = 'fbih';

    public const BRCKO = 'brcko';

    /** @return 'srp'|'fbih'|'brcko'|null entity code; null for non-BiH or unknown city */
    public static function code(GeoCity|int|null $city): ?string
    {
        $city = self::resolve($city);

        return $city !== null && $city->country_code === 'BA' && in_array($city->area_code, [self::SRPSKA, self::FBIH, self::BRCKO], true)
            ? $city->area_code
            : null;
    }

    /**
     * Fiscalization jurisdiction key used by the apps: 'ba-srp' (Republika Srpska), 'ba-fbih' (Federation of BiH).
     * Brcko District returns config('geo.brcko_fiscal_jurisdiction') which is null by default (fail closed):
     * [PROVJERA] the applicable regime for Brcko must be confirmed before it is mapped.
     */
    public static function fiscalJurisdiction(GeoCity|int|null $city): ?string
    {
        return match (self::code($city)) {
            self::SRPSKA => 'ba-srp',
            self::FBIH => 'ba-fbih',
            self::BRCKO => config('geo.brcko_fiscal_jurisdiction') ?: null,
            default => null,
        };
    }

    private static function resolve(GeoCity|int|null $city): ?GeoCity
    {
        return is_int($city) ? GeoCity::query()->find($city) : $city;
    }
}
