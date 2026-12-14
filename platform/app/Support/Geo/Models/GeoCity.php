<?php

namespace App\Support\Geo\Models;

use App\Support\Geo\Geo;
use App\Support\Geo\GeoText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reference data (no tenant columns): city / municipality seat / larger settlement.
 *
 * @property int $id
 * @property int $geonames_id
 * @property string $country_code stored country (Kosovo i Metohija is stored as RS; see effectiveCountry())
 * @property int|null $region_id
 * @property string|null $area_code BiH entity (srp|fbih|brcko) or Serbian area (vojvodina|centralna|kim)
 * @property string $name
 * @property string|null $name_cyr
 * @property string|null $name_en
 * @property string $kind
 * @property string|null $postal_code
 * @property float|null $lat
 * @property float|null $lon
 * @property int|null $population
 * @property string $search
 * @property bool $is_active
 * @property-read GeoRegion|null $region
 */
class GeoCity extends Model
{
    protected $table = 'geo_cities';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lon' => 'float', 'population' => 'integer', 'is_active' => 'boolean'];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(GeoRegion::class, 'region_id');
    }

    /** Country code as presented to the user, honouring GEO_KOSOVO_MODE. */
    public function effectiveCountry(): string
    {
        return Geo::mode() === 'separate' && $this->area_code === 'kim' && $this->country_code === 'RS' ? 'XK' : $this->country_code;
    }

    public function localizedName(?string $locale = null): string
    {
        $locale = Geo::normalizeLocale($locale);
        if (Geo::isCyrillicLocale($locale) && $this->name_cyr) {
            return (string) $this->name_cyr;
        }
        if (str_starts_with($locale, 'en') && $this->name_en) {
            return (string) $this->name_en;
        }

        return (string) $this->name;
    }

    /** Active cities of a country as the user sees it (Kosovo mode aware). */
    public function scopeInCountry(Builder $query, ?string $country): Builder
    {
        $country = $country ? strtoupper($country) : null;
        if ($country === null || $country === '') {
            return $query;
        }
        if (Geo::mode() === 'separate') {
            if ($country === 'XK') {
                return $query->where('country_code', 'RS')->where('area_code', 'kim');
            }
            if ($country === 'RS') {
                return $query->where('country_code', 'RS')->where(fn ($q) => $q->whereNull('area_code')->orWhere('area_code', '!=', 'kim'));
            }
        } elseif ($country === 'XK') {
            return $query->whereRaw('1 = 0'); // no separate country in serbia mode
        }

        return $query->where('country_code', $country);
    }

    /** Prefix search without diacritics: "cacak", "Čačak", "Чачак" all find Čačak; matches the start of any name or alias. */
    public function scopeSearchPrefix(Builder $query, string $text): Builder
    {
        $keys = GeoText::queryKeys($text);
        if ($keys === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($keys) {
            foreach ($keys as $key) {
                $like = GeoText::like($key);
                $q->orWhereRaw("search like ? escape '\\'", ['%|'.$like.'%']);
            }
        });
    }
}
