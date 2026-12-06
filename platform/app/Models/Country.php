<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 13 (migracija 0001_01_01_000016). GLOBALNA referentna tabela — sifarnik
 * drzava, ne tenant podatak, pa NEMA BelongsToTenant (isti obrazac kao PublicHoliday).
 *
 * `primary_market` je iskljucivo redoslijed prikaza (fokus trziste bivse Jugoslavije se nudi
 * prvo), NIKAD dozvola: `locations.country_code` i `organizations.country_code` namjerno nemaju
 * FK na ovu tabelu, pa bilo koja drzava ostaje unosiva i kad nije u sifarniku (produktni zahtjev,
 * vidi komentar grupe 5 u migraciji).
 *
 * @property string $code
 * @property string $name
 * @property array<string, string> $name_localized
 * @property string|null $calling_code
 * @property string|null $currency_code
 * @property string|null $default_timezone
 * @property bool $primary_market
 * @property bool $active
 * @property-read Collection<int, City> $cities
 */
class Country extends Model
{
    protected $table = 'countries';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'code',
        'name',
        'name_localized',
        'calling_code',
        'currency_code',
        'default_timezone',
        'primary_market',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'name_localized' => 'array',
            'primary_market' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<City, $this>
     */
    public function cities(): HasMany
    {
        return $this->hasMany(City::class, 'country_code', 'code');
    }

    /**
     * Naziv na trazenom jeziku sa fallbackom na lokalni (`name`) — sifarnik je i dio javnog
     * filtera, a UI je lokalizovan na bs/sr/hr/sl/mk/en (AGENTS.md "Jezik").
     */
    public function localizedName(string $locale): string
    {
        return $this->name_localized[$locale] ?? $this->name;
    }
}
