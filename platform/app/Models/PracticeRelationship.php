<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 07.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string $status
 * @property string|null $verification_method
 * @property CarbonImmutable|null $verified_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Organization|null $organization
 */
class PracticeRelationship extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'status',
        'verification_method',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }
}
