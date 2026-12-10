<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WaitlistStatus;
use App\Support\Database\TstzRangeCast;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string $service_id
 * @property string|null $location_id
 * @property TimeRange|null $preferred_range
 * @property int $priority
 * @property WaitlistStatus $status
 * @property CarbonImmutable $created_at
 * @property TimeRange|null $offered_slot
 * @property string|null $offered_provider_id
 * @property CarbonImmutable|null $offered_at
 * @property CarbonImmutable|null $offer_expires_at
 * @property bool $offer_notified
 * @property list<string> $declined_offers
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Service|null $service
 * @property-read Location|null $location
 * @property-read Organization|null $organization
 */
class WaitlistEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'service_id',
        'location_id',
        'preferred_range',
        'priority',
        'status',
        'offered_slot',
        'offered_provider_id',
        'offered_at',
        'offer_expires_at',
        'offer_notified',
        'declined_offers',
    ];

    protected function casts(): array
    {
        return [
            'preferred_range' => TstzRangeCast::class,
            'priority' => 'integer',
            'status' => WaitlistStatus::class,
            'created_at' => 'immutable_datetime',
            'offered_slot' => TstzRangeCast::class,
            'offered_at' => 'immutable_datetime',
            'offer_expires_at' => 'immutable_datetime',
            'offer_notified' => 'boolean',
            'declined_offers' => 'array',
        ];
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
