<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Kes javne pretrage direktorijuma, TTL 60 s (ARCHITECTURE.md "Kes i pretraga",
 * DIRECTORY-GEO.md "Keširanje i rate limiting") — namjeran izuzetak od `Cache-Control: no-store`
 * jer direktorijum ne sadrzi zdravstvene podatke.
 *
 * KLJUCNO (ADR-0009, ARCHITECTURE.md): "Rezultat geo pretrage se kesira po (bbox, filteri), ne
 * po korisniku; kes kljuc ne smije sadrzavati koordinate pacijenta." Zato se koordinate ovdje
 * NIKAD ne koriste sirove — zaokruzuju se na geo-celiju (2 decimale ~ 1.1 km na sirini/duzini
 * naseg regiona) prije nego udu u kljuc. Ovo je namjerna gubitna transformacija: dovoljno gruba
 * da ne rekonstruise tacnu lokaciju pretrazivaca, dovoljno fina da razlicite oblasti dobiju
 * razlicit kljuc.
 */
final readonly class DirectoryCache
{
    private const int TTL_SECONDS = 60;

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $resolver
     * @return TReturn
     */
    public function remember(PracticeSearchQuery $query, Closure $resolver): mixed
    {
        return Cache::remember($this->key($query), self::TTL_SECONDS, $resolver);
    }

    public function key(PracticeSearchQuery $query): string
    {
        $geoCell = $query->coordinates !== null
            ? sprintf('geo:%.2f,%.2f', $query->coordinates->latitude, $query->coordinates->longitude)
            : 'city:'.mb_strtolower(trim((string) $query->city));

        return implode('|', [
            'directory-search-v1',
            $geoCell,
            $query->radiusKm,
            $query->service ?? '-',
            $query->language ?? '-',
            self::flag($query->openNow),
            self::flag($query->emergency),
            self::flag($query->acceptingNewPatients),
            $query->priceMin ?? '-',
            $query->priceMax ?? '-',
            $query->sort->value,
            $query->page,
            $query->perPage,
        ]);
    }

    private static function flag(?bool $value): string
    {
        return $value === null ? 'null' : ($value ? '1' : '0');
    }
}
