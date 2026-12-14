<?php

namespace App\Support\Geo\Models;

use App\Support\Geo\Geo;
use Illuminate\Database\Eloquent\Model;

/**
 * Reference data (not tenant data, no organization_id): countries of the geo list.
 *
 * @property string $code
 * @property string|null $iso3
 * @property string|null $name_sr
 * @property string|null $name_sr_cyrl
 * @property string|null $name_bs
 * @property string|null $name_hr
 * @property string|null $name_en
 * @property string|null $phone_code
 * @property string|null $currency_code
 * @property string|null $currency_name
 * @property bool $separate_mode_only
 */
class GeoCountry extends Model
{
    protected $table = 'geo_countries';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['separate_mode_only' => 'boolean'];
    }

    public function localizedName(?string $locale = null): string
    {
        $locale = Geo::normalizeLocale($locale);
        $name = match (true) {
            Geo::isCyrillicLocale($locale) => $this->name_sr_cyrl,
            str_starts_with($locale, 'bs') => $this->name_bs,
            str_starts_with($locale, 'hr') => $this->name_hr,
            str_starts_with($locale, 'en') => $this->name_en,
            default => $this->name_sr,
        };

        return (string) ($name ?: ($this->name_en ?: $this->code));
    }
}
