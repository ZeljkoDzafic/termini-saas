<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database\DateRangeCast;
use App\Support\Database\Values\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 05. Nije tenant-owned: staratelj je globalni odnos izmedju dva
 * platformska identiteta, ne podatak jedne ordinacije (vidi napomena u schema.sql).
 *
 * @property string $id
 * @property string $patient_identity_id
 * @property string|null $guardian_patient_identity_id
 * @property string|null $guardian_user_id
 * @property string $relationship
 * @property DateRange $valid_range
 * @property string|null $evidence_object_key
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read PatientIdentity|null $guardianPatientIdentity
 * @property-read User|null $guardianUser
 */
class Guardianship extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'patient_identity_id',
        'guardian_patient_identity_id',
        'guardian_user_id',
        'relationship',
        'valid_range',
        'evidence_object_key',
    ];

    protected function casts(): array
    {
        return [
            'valid_range' => DateRangeCast::class,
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
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function guardianPatientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class, 'guardian_patient_identity_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function guardianUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guardian_user_id');
    }
}
