<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Serija ponavljajucih termina: recept (ucestalost, kraj, izuzeci). Svaki termin serije je obican `appointments` red sa `series_id`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property string $service_id
 * @property string $provider_id
 * @property string $patient_identity_id
 * @property string $frequency
 * @property CarbonImmutable $starts_at
 * @property int|null $occurrences
 * @property CarbonImmutable|null $until_date
 * @property list<string> $excluded_dates
 * @property string $status
 * @property string|null $created_by_user_id
 * @property CarbonImmutable|null $cancelled_at
 */
class AppointmentSeries extends Model
{
    use BelongsToTenant, HasUuids;

    public const string WEEKLY = 'weekly';

    public const string BIWEEKLY = 'biweekly';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'appointment_series';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'service_id',
        'provider_id',
        'patient_identity_id',
        'frequency',
        'starts_at',
        'occurrences',
        'until_date',
        'excluded_dates',
        'status',
        'created_by_user_id',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'until_date' => 'immutable_date',
            'occurrences' => 'integer',
            'excluded_dates' => 'array',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'series_id');
    }
}
