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
 * db/schema.sql sekcija 03. Pozitivan interval: raspored angazmana stomatologa.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $engagement_id
 * @property string|null $location_id
 * @property int $weekday
 * @property string $starts_at
 * @property string $ends_at
 * @property DateRange $effective_range
 * @property-read ProviderEngagement|null $engagement
 * @property-read Location|null $location
 * @property-read Organization|null $organization
 */
class EngagementSchedule extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'engagement_id',
        'location_id',
        'weekday',
        'starts_at',
        'ends_at',
        'effective_range',
    ];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'effective_range' => DateRangeCast::class,
        ];
    }

    /**
     * @return BelongsTo<ProviderEngagement, $this>
     */
    public function engagement(): BelongsTo
    {
        return $this->belongsTo(ProviderEngagement::class, 'engagement_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
