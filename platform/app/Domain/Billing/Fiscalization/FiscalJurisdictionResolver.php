<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\Exceptions\UnsupportedFiscalJurisdictionException;
use App\Enums\FiscalJurisdiction;
use App\Models\Organization;

/**
 * Odredjuje fiskalnu jurisdikciju organizacije iz `organizations.country_code` +
 * `organizations.subdivision_code` (ISO 3166-2).
 *
 * Odvojena klasa (a ne metoda na enumu ili na modelu) zato sto je ovo POSLOVNO PRAVILO sa poreskom
 * posljedicom: pogresno rijesena jurisdikcija znaci promet prijavljen pogresnom poreskom organu.
 * Kao takvo mora biti testirano izolovano i imati jedno mjesto izmjene.
 *
 * Mapiranje:
 *   BA + BA-BIH -> ba-fbih   (Federacija BiH)
 *   BA + BA-SRP -> ba-srp    (Republika Srpska)
 *   RS          -> rs        (Srbija)
 *   MK          -> mk        (Sjeverna Makedonija)
 *
 * SVE ostalo je FAIL-CLOSED (UnsupportedFiscalJurisdictionException), ukljucujuci:
 *   - BA bez `subdivision_code`: "BA" nije dovoljna informacija jer fiskalizacija u BiH nije
 *     drzavna nego entitetska. NE pretpostavlja se FBiH.
 *   - BA + BA-BRC (Brcko distrikt): nije u invoices.fiscal_jurisdiction CHECK listi i nije
 *     implementirano — vidi UnsupportedFiscalJurisdictionException::forBrckoDistrict().
 *   - HR / SI / ME i ostale drzave u kojima platforma radi ali fiskalizacija nije implementirana.
 */
final readonly class FiscalJurisdictionResolver
{
    /**
     * @throws UnsupportedFiscalJurisdictionException
     */
    public function resolve(Organization $organization): FiscalJurisdiction
    {
        $country = strtoupper(trim($organization->country_code));

        $subdivisionRaw = $organization->subdivision_code;
        $subdivision = is_string($subdivisionRaw) && trim($subdivisionRaw) !== ''
            ? strtoupper(trim($subdivisionRaw))
            : null;

        if ($country === 'BA') {
            // Prihvata se i puni ISO 3166-2 oblik ('BA-SRP') i kratki sufiks ('SRP') — unutar BA su
            // oba jednoznacna, a stariji redovi u bazi mogu nositi kratki oblik.
            return match ($subdivision) {
                'BA-BIH', 'BIH' => FiscalJurisdiction::BosniaFbih,
                'BA-SRP', 'SRP' => FiscalJurisdiction::BosniaSrpska,
                'BA-BRC', 'BRC' => throw UnsupportedFiscalJurisdictionException::forBrckoDistrict($organization),
                default => throw UnsupportedFiscalJurisdictionException::forOrganization($organization, $subdivision),
            };
        }

        return match ($country) {
            'RS' => FiscalJurisdiction::Serbia,
            'MK' => FiscalJurisdiction::NorthMacedonia,
            default => throw UnsupportedFiscalJurisdictionException::forOrganization($organization, $subdivision),
        };
    }
}
