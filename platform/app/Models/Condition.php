<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Enums\ConditionClinicalStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 05 — tabela "conditions". Ustav §4: korekcija ide kroz supersedes_id.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $encounter_id
 * @property string|null $author_provider_id
 * @property string|null $condition_code
 * @property string $condition_text
 * @property ConditionClinicalStatus $clinical_status
 * @property CarbonImmutable|null $onset_date
 * @property ClinicalRecordStatus $record_status
 * @property CarbonImmutable $effective_at
 * @property string|null $supersedes_id
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Encounter|null $encounter
 * @property-read Provider|null $authorProvider
 * @property-read Condition|null $supersedes
 * @property-read Organization|null $organization
 */
class Condition extends Model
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
        'condition_code',
        'condition_text',
        'clinical_status',
        'onset_date',
        'record_status',
        'effective_at',
        'supersedes_id',
    ];

    protected function casts(): array
    {
        return [
            'clinical_status' => ConditionClinicalStatus::class,
            'onset_date' => 'immutable_date',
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
     * @return BelongsTo<Condition, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
