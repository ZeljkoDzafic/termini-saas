<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 05 — lokalni karton: vlasnistvo ordinacije nad globalnim
 * patient_identity (AGENTS.md "Najvaznija arhitekturna cinjenica"). Pokriveno RLS-om
 * (migracija 0001_01_01_000013).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $local_record_number
 * @property string $status
 * @property list<mixed> $alerts_summary
 * @property CarbonImmutable|null $anamnesis_reviewed_at
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Organization|null $organization
 */
class OrganizationPatientRecord extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'local_record_number',
        'status',
        'alerts_summary',
        'anamnesis_reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'alerts_summary' => 'array',
            'anamnesis_reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    /** Anamneza nikad pregledana ili starija od godinu dana. */
    public function anamnesisStale(): bool
    {
        return $this->anamnesis_reviewed_at === null || $this->anamnesis_reviewed_at->lessThan(CarbonImmutable::now()->subYear());
    }
}
