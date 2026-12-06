<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Enums\FiscalJurisdiction;
use App\Models\Organization;
use RuntimeException;

/**
 * Baceno kad se za organizaciju ne moze jednoznacno odrediti fiskalna jurisdikcija.
 *
 * FAIL-CLOSED je namjeran i nije pregovorljiv: placena a nefiskalizovana faktura je poreski
 * prekrsaj, ne kozmeticki nedostatak. Tihi no-op (npr. "nema adaptera, preskoci") bi proizveo
 * promet koji nikad nije prijavljen — zato FiscalizationRouter radije pukne.
 *
 * Poznati slucajevi koji ovdje zavrse:
 *
 *  - `subdivision_code` je NULL za BA organizaciju: fiskalna jurisdikcija u BiH je entitetska,
 *    ne drzavna, pa "BA" bez entiteta NIJE dovoljna informacija. Rjesenje je popuniti
 *    `organizations.subdivision_code`, ne pretpostaviti FBiH jer je veca.
 *  - BA + 'BA-BRC' (Brcko distrikt): NIJE u invoices.fiscal_jurisdiction CHECK listi
 *    ('ba-fbih','ba-srp','rs','mk') i NIJE implementiran. Brcko distrikt ima sopstvenu poresku
 *    upravu i sopstveni zakonski okvir, a koji od entitetskih fiskalnih sistema (ako ijedan) se
 *    tamo primjenjuje je pitanje za zvanicnu dokumentaciju i ovlastenog integratora — NE za
 *    pretpostavku u kodu. Do tada je fiskalizacija za BA-BRC eksplicitno nepodrzana.
 *  - Drzave u kojima platforma radi ali fiskalizacija nije implementirana (HR, SI, ME): direktorij
 *    i booking rade, naplata sa fiskalnim racunom ne.
 */
final class UnsupportedFiscalJurisdictionException extends RuntimeException
{
    public static function forOrganization(Organization $organization, ?string $subdivisionCode): self
    {
        return new self(sprintf(
            'Za organizaciju %s (country_code=%s, subdivision_code=%s) ne postoji podrzana fiskalna '.
            'jurisdikcija. Podrzane su: %s. Fiskalizacija je namjerno fail-closed — placena a '.
            'nefiskalizovana faktura je poreski problem, pa se ovdje baca izuzetak umjesto tihog '.
            'preskakanja. Popuni organizations.subdivision_code (ISO 3166-2, npr. BA-BIH ili BA-SRP) '.
            'ili implementiraj adapter za tu jurisdikciju.',
            $organization->id,
            $organization->country_code,
            $subdivisionCode ?? 'NULL',
            implode(', ', FiscalJurisdiction::values()),
        ));
    }

    public static function forBrckoDistrict(Organization $organization): self
    {
        return new self(sprintf(
            'Organizacija %s je u Brcko distriktu (subdivision_code=BA-BRC). Fiskalizacija za Brcko '.
            'distrikt NIJE implementirana i BA-BRC nije u invoices.fiscal_jurisdiction CHECK listi. '.
            'Brcko distrikt ima sopstvenu poresku upravu i sopstveni zakonski okvir; koji fiskalni '.
            'sistem se tamo primjenjuje mora biti potvrdjeno iz zvanicne dokumentacije i kod '.
            'ovlastenog servisera — kod NE SMIJE pretpostaviti da je isti kao FBiH ili RS, jer bi '.
            'pogresna jurisdikcija znacila prijavljen promet pogresnom poreskom organu.',
            $organization->id,
        ));
    }
}
