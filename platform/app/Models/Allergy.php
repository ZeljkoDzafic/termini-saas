<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 05. verification_status nema CHECK u bazi (default 'unconfirmed') i
 * namjerno ostaje plain string — semantika (unconfirmed/confirmed/refuted?) nije eksplicitno
 * definisana DB constraintom pa se ne pretpostavlja enum vrijednosti.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $substance_code
 * @property string $substance_text
 * @property string|null $criticality
 * @property string|null $reaction
 * @property string $verification_status
 * @property string|null $recorded_by
 * @property CarbonImmutable $recorded_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Provider|null $recordedBy
 * @property-read Organization|null $organization
 */
class Allergy extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'substance_code',
        'substance_text',
        'criticality',
        'reaction',
        'verification_status',
        'recorded_by',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'immutable_datetime',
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
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'recorded_by');
    }
}
