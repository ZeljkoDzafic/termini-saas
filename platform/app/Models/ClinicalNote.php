<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * db/schema.sql sekcija 05. content_enc je bytea (enkriptovan sadrzaj), dekriptovanje je posao
 * domenskog sloja. Ustav §4: potpisana biljeska se ne mijenja — nova verzija ide kroz
 * supersedes_id, ne UPDATE postojeceg reda.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $encounter_id
 * @property string|null $author_provider_id
 * @property string $note_type
 * @property string $content_enc
 * @property ClinicalRecordStatus $status
 * @property string|null $supersedes_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $signed_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Encounter|null $encounter
 * @property-read Provider|null $authorProvider
 * @property-read ClinicalNote|null $supersedes
 * @property-read ClinicalNote|null $supersededBy
 * @property-read Organization|null $organization
 */
class ClinicalNote extends Model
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
        'note_type',
        'content_enc',
        'status',
        'supersedes_id',
        'signed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ClinicalRecordStatus::class,
            'created_at' => 'immutable_datetime',
            'signed_at' => 'immutable_datetime',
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
     * @return BelongsTo<ClinicalNote, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /**
     * @return HasOne<ClinicalNote, $this>
     */
    public function supersededBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_id');
    }
}
