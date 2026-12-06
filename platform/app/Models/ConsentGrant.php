<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsentStatus;
use App\Support\Database\ArrayOfStringsCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 07. Ustav §2: pacijent kontrolise dijeljenje. Namjerno bez
 * BelongsToTenant — grant nije vlasnistvo jedne organizacije vec izdaje pacijent tacno
 * odredjenoj primalac-organizaciji (recipient_organization_id); RLS ga namjerno ne pokriva
 * (ADR-0007), provjera validnosti i opsega ide kroz policy sloj pri svakom pristupu.
 *
 * @property string $id
 * @property string $patient_identity_id
 * @property string $recipient_organization_id
 * @property list<string> $source_organization_ids
 * @property list<string> $scopes
 * @property string $purpose
 * @property ConsentStatus $status
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_until
 * @property CarbonImmutable|null $revoked_at
 * @property string $notice_version
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Organization|null $recipientOrganization
 * @property-read Collection<int, AccessAuditLog> $accessAuditLogs
 */
class ConsentGrant extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'patient_identity_id',
        'recipient_organization_id',
        'source_organization_ids',
        'scopes',
        'purpose',
        'status',
        'valid_from',
        'valid_until',
        'revoked_at',
        'notice_version',
    ];

    protected function casts(): array
    {
        return [
            'source_organization_ids' => ArrayOfStringsCast::class,
            'scopes' => ArrayOfStringsCast::class,
            'status' => ConsentStatus::class,
            'valid_from' => 'immutable_datetime',
            'valid_until' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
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
     * @return BelongsTo<Organization, $this>
     */
    public function recipientOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'recipient_organization_id');
    }

    /**
     * @return HasMany<AccessAuditLog, $this>
     */
    public function accessAuditLogs(): HasMany
    {
        return $this->hasMany(AccessAuditLog::class, 'consent_grant_id');
    }
}
