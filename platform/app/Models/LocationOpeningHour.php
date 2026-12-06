<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database\DateRangeCast;
use App\Support\Database\Values\DateRange;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 03. Pozitivan interval dostupnosti (vidi data-model.md "Radno vrijeme i
 * negativni intervali") — opens_at/closes_at su `time` bez timezone, jer timezone nosi
 * locations.timezone, ne pojedinacni interval.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property int $weekday
 * @property string|null $opens_at
 * @property string|null $closes_at
 * @property DateRange $effective_range
 * @property string|null $note
 * @property-read Location|null $location
 * @property-read Organization|null $organization
 */
class LocationOpeningHour extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'weekday',
        'opens_at',
        'closes_at',
        'effective_range',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'effective_range' => DateRangeCast::class,
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
