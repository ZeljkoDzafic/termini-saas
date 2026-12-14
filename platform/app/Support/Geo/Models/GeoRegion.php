<?php

namespace App\Support\Geo\Models;

use App\Support\Geo\Geo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reference data (no tenant columns): administrative unit (BiH entity / canton / municipality, Serbian area / okrug,
 * Croatian county, municipality, ...). `type` is one of entity, canton, municipality, oblast, okrug, zupanija.
 */
class GeoRegion extends Model
{
    protected $table = 'geo_regions';

    public $timestamps = false;

    protected $guarded = [];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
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

    /** First ancestor (or self) of the given type, or null. */
    public function ancestorOfType(string $type): ?self
    {
        $node = $this;
        for ($i = 0; $i < 6 && $node !== null; $i++) {
            if ($node->type === $type) {
                return $node;
            }
            $node = $node->parent;
        }

        return null;
    }
}
