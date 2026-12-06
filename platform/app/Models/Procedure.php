<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Enums\ProcedureStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 05 — tabela "procedures".
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $encounter_id
 * @property string|null $tooth_event_id
 * @property string|null $treatment_plan_id
 * @property string|null $author_provider_id
 * @property string|null $procedure_code
 * @property string $procedure_text
 * @property ProcedureStatus $status
 * @property CarbonImmutable|null $performed_at
 * @property ClinicalRecordStatus $record_status
 * @property string|null $supersedes_id
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Encounter|null $encounter
 * @property-read ToothEvent|null $toothEvent
 * @property-read TreatmentPlan|null $treatmentPlan
 * @property-read Provider|null $authorProvider
 * @property-read Procedure|null $supersedes
 * @property-read Organization|null $organization
 */
class Procedure extends Model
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
        'tooth_event_id',
        'treatment_plan_id',
        'author_provider_id',
        'procedure_code',
        'procedure_text',
        'status',
        'performed_at',
        'record_status',
        'supersedes_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProcedureStatus::class,
            'performed_at' => 'immutable_datetime',
            'record_status' => ClinicalRecordStatus::class,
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
     * @return BelongsTo<ToothEvent, $this>
     */
    public function toothEvent(): BelongsTo
    {
        return $this->belongsTo(ToothEvent::class);
    }

    /**
     * @return BelongsTo<TreatmentPlan, $this>
     */
    public function treatmentPlan(): BelongsTo
    {
        return $this->belongsTo(TreatmentPlan::class);
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function authorProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'author_provider_id');
    }

    /**
     * @return BelongsTo<Procedure, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
