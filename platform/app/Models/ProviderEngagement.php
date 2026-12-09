<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database\ArrayOfStringsCast;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 02 — angazman stomatologa (globalan) u konkretnoj ordinaciji
 * (tenant-owned), zato ima svoj organization_id iako je izvediv preko provider_id.
 *
 * @property string $id
 * @property string $provider_id
 * @property string $organization_id
 * @property string|null $location_id
 * @property string $relationship_type
 * @property string $role
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property bool $booking_enabled
 * @property bool $accepting_new_patients
 * @property list<string> $age_groups
 * @property int|null $max_bookings_per_day
 * @property-read Provider|null $provider
 * @property-read Location|null $location
 * @property-read Collection<int, EngagementSchedule> $schedules
 * @property-read Organization|null $organization
 */
class ProviderEngagement extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'provider_id',
        'organization_id',
        'location_id',
        'relationship_type',
        'role',
        'starts_on',
        'ends_on',
        'booking_enabled',
        'accepting_new_patients',
        'age_groups',
        'max_bookings_per_day',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'booking_enabled' => 'boolean',
            'accepting_new_patients' => 'boolean',
            'age_groups' => ArrayOfStringsCast::class,
            'max_bookings_per_day' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return HasMany<EngagementSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(EngagementSchedule::class, 'engagement_id');
    }
}
