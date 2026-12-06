<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

/**
 * Stabilna boja stomatologa u kalendaru: izvedena iz ID-a, pa je ista na svakom ekranu i za svakog
 * korisnika bez dodatne kolone u bazi. Paleta je birana da se razlikuje od boja statusa termina
 * (status ostaje lijeva traka, doktor desna traka i tacka u zaglavlju).
 */
final class ProviderColor
{
    private const PALETTE = ['#2563EB', '#DB2777', '#0D9488', '#EA580C', '#7C3AED', '#65A30D', '#0891B2', '#C026D3', '#B45309', '#4F46E5'];

    public static function for(?string $providerId): ?string
    {
        if ($providerId === null || $providerId === '') {
            return null;
        }

        return self::PALETTE[crc32($providerId) % count(self::PALETTE)];
    }
}
