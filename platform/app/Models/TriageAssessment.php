<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06. Ustav §1: AI izlaz (output/urgency) se ne predstavlja kao
 * dijagnoza. organization_id je nullable (anonimna trijaza prije izbora ordinacije) — takvi
 * redovi nisu vidljivi ni u jednom tenant kontekstu pod RLS politikom (sekcija 13); pristup
 * tim redovima ide kroz aplikacioni put koji koristi withoutTenantScope(), ne obican upit.
 *
 * @property string $id
 * @property string|null $organization_id
 * @property string|null $patient_identity_id
 * @property string|null $input_enc
 * @property array<string, mixed> $output
 * @property string $urgency
 * @property string|null $model_name
 * @property string|null $model_version
 * @property string|null $prompt_version
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read User|null $reviewedBy
 * @property-read Organization|null $organization
 */
class TriageAssessment extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'input_enc',
        'output',
        'urgency',
        'model_name',
        'model_version',
        'prompt_version',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'output' => 'array',
            'reviewed_at' => 'immutable_datetime',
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
