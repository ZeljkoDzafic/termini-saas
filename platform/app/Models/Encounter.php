<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 05 — kliniciki susret; agregator za bilješke/nalaze/procedure nastale
 * u toj posjeti. Pokriveno RLS-om.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string $provider_id
 * @property string|null $location_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property ClinicalRecordStatus $status
 * @property CarbonImmutable|null $signed_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Provider|null $provider
 * @property-read Location|null $location
 * @property-read Collection<int, ClinicalNote> $clinicalNotes
 * @property-read Collection<int, Medication> $medications
 * @property-read Collection<int, Condition> $conditions
 * @property-read Collection<int, Observation> $observations
 * @property-read Collection<int, ToothEvent> $toothEvents
 * @property-read Collection<int, TreatmentPlan> $treatmentPlans
 * @property-read Collection<int, Procedure> $procedures
 * @property-read Organization|null $organization
 */
class Encounter extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'provider_id',
        'location_id',
        'started_at',
        'ended_at',
        'status',
        'signed_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'status' => ClinicalRecordStatus::class,
            'signed_at' => 'immutable_datetime',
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
     * @return HasMany<ClinicalNote, $this>
     */
    public function clinicalNotes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class);
    }

    /**
     * @return HasMany<Medication, $this>
     */
    public function medications(): HasMany
    {
        return $this->hasMany(Medication::class);
    }

    /**
     * @return HasMany<Condition, $this>
     */
    public function conditions(): HasMany
    {
        return $this->hasMany(Condition::class);
    }

    /**
     * @return HasMany<Observation, $this>
     */
    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    /**
     * @return HasMany<ToothEvent, $this>
     */
    public function toothEvents(): HasMany
    {
        return $this->hasMany(ToothEvent::class);
    }

    /**
     * @return HasMany<TreatmentPlan, $this>
     */
    public function treatmentPlans(): HasMany
    {
        return $this->hasMany(TreatmentPlan::class);
    }

    /**
     * @return HasMany<Procedure, $this>
     */
    public function procedures(): HasMany
    {
        return $this->hasMany(Procedure::class);
    }
}
