<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Enums\Dentition;
use App\Support\Database\ArrayOfStringsCast;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 05 — odontogram (data-model.md "Odontogram"). tooth_code je FDI
 * numeracija; surfaces je niz dozvoljenih povrsina zuba.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $encounter_id
 * @property string|null $author_provider_id
 * @property Dentition $dentition
 * @property string $tooth_code
 * @property list<string> $surfaces
 * @property string $event_type
 * @property string|null $clinical_code
 * @property array<string, mixed> $payload
 * @property ClinicalRecordStatus $record_status
 * @property CarbonImmutable $effective_at
 * @property string|null $supersedes_id
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Encounter|null $encounter
 * @property-read Provider|null $authorProvider
 * @property-read ToothEvent|null $supersedes
 * @property-read Collection<int, Procedure> $procedures
 * @property-read Organization|null $organization
 */
class ToothEvent extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'encounter_id',
        'author_provider_id',
        'dentition',
        'tooth_code',
        'surfaces',
        'event_type',
        'clinical_code',
        'payload',
        'record_status',
        'effective_at',
        'supersedes_id',
    ];

    protected function casts(): array
    {
        return [
            'dentition' => Dentition::class,
            'surfaces' => ArrayOfStringsCast::class,
            'payload' => 'array',
            'record_status' => ClinicalRecordStatus::class,
            'effective_at' => 'immutable_datetime',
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
     * @return BelongsTo<Encounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class);
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function authorProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'author_provider_id');
    }

    /**
     * @return BelongsTo<ToothEvent, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /**
     * @return HasMany<Procedure, $this>
     */
    public function procedures(): HasMany
    {
        return $this->hasMany(Procedure::class);
    }
}
