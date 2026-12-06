<?php

declare(strict_types=1);

namespace App\Domain\Directory\Geo;

/**
 * Sifarnik ISO 3166-2 poddjela (`organizations.subdivision_code`, `locations.subdivision_code`,
 * `cities.subdivision_code`, `public_holidays.subdivision_code`).
 *
 * Zasto uopste postoji: u BiH fiskalna jurisdikcija NIJE drzavna nego entitetska (FBiH i RS imaju
 * odvojene sisteme — vidi App\Domain\Billing\Fiscalization\FiscalJurisdictionResolver), a i
 * praznici su entitetski (App\Domain\Availability\PublicHolidayResolver). `country_code` sam nije
 * dovoljna informacija ni za jedno ni za drugo, pa se poddjela nudi kao zatvoreniji sifarnik od
 * grada — pogresno ukucan entitetski kod tiho izbaci ordinaciju iz fiskalizacije, sto je poreski,
 * ne kozmeticki problem.
 *
 * Ipak ni ovo NIJE tvrdo ogranicenje (isti produktni zahtjev kao za gradove/drzave): baza nema ni
 * CHECK ni FK nad tim kolonama, a optionsFor() zadrzava i vrijednost koja nije u sifarniku (vidi
 * withStoredValue()) da UI nikad tiho ne obrise postojeci kod.
 *
 * Trenutno je popunjena samo BiH — jedina drzava u regionu gdje poddjela mijenja ponasanje
 * sistema. Kad se dodaju poddjele Srbije, Hrvatske itd., mijenja se samo ova klasa, ne forme.
 */
final class SubdivisionCatalog
{
    /** ISO 3166-2:BA — isti kodovi koje koristi Database\Seeders\PublicHolidaySeeder. */
    public const array BOSNIA = [
        'BA-BIH' => 'Federacija Bosne i Hercegovine',
        'BA-SRP' => 'Republika Srpska',
        'BA-BRC' => 'Brčko distrikt',
    ];

    /**
     * Poddjele za datu drzavu; prazan niz znaci "za ovu drzavu sifarnik poddjela ne postoji", sto
     * je legitiman ishod (kolona je nullable, NULL = drzavni nivo), ne greska.
     *
     * @return array<string, string>
     */
    public static function optionsFor(?string $countryCode): array
    {
        if ($countryCode === null) {
            return [];
        }

        return match (mb_strtoupper(trim($countryCode))) {
            'BA' => self::BOSNIA,
            default => [],
        };
    }

    /**
     * Dodaje trenutno sacuvanu vrijednost u listu opcija ako je nema — bez ovoga bi Filament
     * `Select` prikazao prazno polje za kod van sifarnika i snimanje bi ga TIHO obrisalo.
     *
     * @param  array<string, string>  $options
     * @return array<string, string>
     */
    public static function withStoredValue(array $options, mixed $storedValue): array
    {
        if (! is_string($storedValue) || $storedValue === '' || array_key_exists($storedValue, $options)) {
            return $options;
        }

        $options[$storedValue] = $storedValue.' (van šifarnika)';

        return $options;
    }
}
