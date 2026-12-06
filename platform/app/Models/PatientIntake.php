<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Samoprijava novog pacijenta preko QR koda (spec 002 PX-16). Licni i zdravstveni podaci su
 * sifrovani (EncryptedBinary); citanje ide kroz PatientIntakeService, koji ga auditira.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property mixed $legal_name_enc
 * @property mixed $date_of_birth_enc
 * @property mixed $contact_enc
 * @property mixed $questionnaire_enc
 * @property string $status
 * @property string|null $patient_identity_id
 * @property string|null $reviewed_by_user_id
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $created_at
 * @property-read Location|null $location
 */
class PatientIntake extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'legal_name_enc',
        'date_of_birth_enc',
        'contact_enc',
        'questionnaire_enc',
        'status',
        'patient_identity_id',
        'reviewed_by_user_id',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
