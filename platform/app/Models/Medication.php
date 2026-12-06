<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Enums\MedicationStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 05. Ustav §4: korekcija ide kroz supersedes_id, ne UPDATE.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $encounter_id
 * @property string|null $author_provider_id
 * @property string|null $medication_code
 * @property string $medication_text
 * @property string|null $dosage_text
 * @property MedicationStatus $medication_status
 * @property ClinicalRecordStatus $record_status
 * @property CarbonImmutable $effective_at
 * @property string|null $supersedes_id
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Encounter|null $encounter
 * @property-read Provider|null $authorProvider
 * @property-read Medication|null $supersedes
 * @property-read Organization|null $organization
 */
class Medication extends Model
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
        'medication_code',
        'medication_text',
        'dosage_text',
        'medication_status',
        'record_status',
        'effective_at',
        'supersedes_id',
    ];

    protected function casts(): array
    {
        return [
            'medication_status' => MedicationStatus::class,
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
     * @return BelongsTo<Medication, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
