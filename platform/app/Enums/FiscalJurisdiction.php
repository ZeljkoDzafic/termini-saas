<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 09 — invoices.fiscal_jurisdiction CHECK constraint
// ('ba-fbih','ba-srp','rs','mk'). Fiskalna jurisdikcija u BiH NIJE drzavna nego entitetska (FBiH
// i RS imaju odvojene zakone i odvojene poreske uprave), pa `country_code` sam nije dovoljan —
// zato postoje dvije 'ba-*' vrijednosti, a ne jedna 'ba'.
//
// VAZNO: ovaj enum je samo IDENTIFIKATOR jurisdikcije (kljuc za config i za kolonu u bazi). Ne
// tvrdi nista o tacnom protokolu, formatu polja ni obaveznim podacima te poreske uprave — vidi
// docblock svakog adaptera u App\Domain\Billing\Fiscalization.
enum FiscalJurisdiction: string
{
    case BosniaFbih = 'ba-fbih';
    case BosniaSrpska = 'ba-srp';
    case Serbia = 'rs';
    case NorthMacedonia = 'mk';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Citljiv naziv poreskog organa — koristi se SAMO u porukama izuzetaka i logovima. Nikad kao
     * kljuc konfiguracije ni kao vrijednost kolone.
     */
    public function taxAuthorityLabel(): string
    {
        return match ($this) {
            self::BosniaFbih => 'Federacija BiH (Poreska uprava FBiH)',
            self::BosniaSrpska => 'Republika Srpska (Poreska uprava RS)',
            self::Serbia => 'Srbija (Poreska uprava Srbije, SUF)',
            self::NorthMacedonia => 'Sjeverna Makedonija (UJP)',
        };
    }
}
