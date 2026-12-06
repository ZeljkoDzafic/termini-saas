<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 13 (migracija 0001_01_01_000016). GLOBALNA referentna tabela — sifarnik
 * gradova, ne tenant podatak, pa NEMA BelongsToTenant (isti obrazac kao PublicHoliday).
 *
 * `latitude`/`longitude` su koordinate GRADA — javni geografski podatak, ne podatak o pacijentu;
 * ADR-0009 (zabrana persistovanja koordinata pacijenta) se ovdje NE primjenjuje, isto kao ni na
 * `locations.latitude` (vidi docblock modela Location).
 *
 * `name` je lokalni oblik SA dijakritikom (prikaz), `name_ascii` predracunat kanonski kljuc bez
 * dijakritike (pretraga/index), `name_localized` drzi cirilicnu i ostale varijante — pretraga
 * preko App\Domain\Directory\Geo\CityLookup mora naci grad u SVA tri oblika (FR-011,
 * LANGUAGES-I18N.md "Transliteracija za pretragu").
 *
 * Sifarnik NIJE ogranicenje: `locations.city` ostaje slobodan tekst bez FK na ovu tabelu, pa grad
 * koji nije u sifarniku i dalje mora biti unosiv (produktni zahtjev).
 *
 * @property string $id
 * @property string $country_code
 * @property string|null $subdivision_code
 * @property string $name
 * @property string $name_ascii
 * @property array<string, string> $name_localized
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $population
 * @property bool $active
 * @property-read Country|null $country
 */
class City extends Model
{
    use HasUuids;

    protected $table = 'cities';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'country_code',
        'subdivision_code',
        'name',
        'name_ascii',
        'name_localized',
        'latitude',
        'longitude',
        'population',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'name_localized' => 'array',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'population' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }
}
