<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 05. value_numeric je `numeric` bez fiksne preciznosti/skale — namjerno
 * bez decimal:N casta da se ne pretpostavi skala koju baza ne garantuje.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $encounter_id
 * @property string|null $author_provider_id
 * @property string|null $observation_code
 * @property string|null $observation_text
 * @property string|null $value_text
 * @property string|null $value_numeric
 * @property string|null $unit
 * @property ClinicalRecordStatus $record_status
 * @property CarbonImmutable $effective_at
 * @property string|null $supersedes_id
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Encounter|null $encounter
 * @property-read Provider|null $authorProvider
 * @property-read Observation|null $supersedes
 * @property-read Organization|null $organization
 */
class Observation extends Model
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
        'observation_code',
        'observation_text',
        'value_text',
        'value_numeric',
        'unit',
        'record_status',
        'effective_at',
        'supersedes_id',
    ];

    protected function casts(): array
    {
        return [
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
     * @return BelongsTo<Observation, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
