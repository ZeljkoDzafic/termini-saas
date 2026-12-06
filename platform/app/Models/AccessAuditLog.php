<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * db/schema.sql sekcija 11. Stvarni PRIMARY KEY je kompozitan (id, occurred_at) — obavezan
 * zbog PARTITION BY RANGE (occurred_at); Eloquent ne podrzava kompozitne kljuceve, pa je
 * $primaryKey='id' dovoljan za find()/save() jer je `id` GENERATED ALWAYS AS IDENTITY na
 * roditeljskoj tabeli i ostaje globalno jedinstven kroz sve particije.
 *
 * Ustav §4: audit log je append-only. Baza to blokira sa `REVOKE UPDATE, DELETE ON
 * access_audit_logs FROM PUBLIC` (schema.sql sekcija 11), ali model mora pasti RANIJE i sa
 * jasnijom porukom nego sirova PostgreSQL greska o nedozvoljenom pristupu.
 *
 * @property int $id
 * @property CarbonImmutable $occurred_at
 * @property string|null $actor_user_id
 * @property string|null $acting_organization_id
 * @property string|null $patient_identity_id
 * @property string $action
 * @property string $resource_type
 * @property string|null $resource_id
 * @property string|null $purpose
 * @property string|null $consent_grant_id
 * @property string $result
 * @property array<string, mixed> $context
 * @property-read User|null $actor
 * @property-read Organization|null $actingOrganization
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read ConsentGrant|null $consentGrant
 */
class AccessAuditLog extends Model
{
    protected $table = 'access_audit_logs';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'occurred_at',
        'actor_user_id',
        'acting_organization_id',
        'patient_identity_id',
        'action',
        'resource_type',
        'resource_id',
        'purpose',
        'consent_grant_id',
        'result',
        'context',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'context' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function actingOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'acting_organization_id');
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    /**
     * @return BelongsTo<ConsentGrant, $this>
     */
    public function consentGrant(): BelongsTo
    {
        return $this->belongsTo(ConsentGrant::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $options
     */
    public function update(array $attributes = [], array $options = []): never
    {
        throw new LogicException('access_audit_logs je append-only (Ustav §4) — UPDATE nije dozvoljen.');
    }

    public function delete(): never
    {
        throw new LogicException('access_audit_logs je append-only (Ustav §4) — DELETE nije dozvoljen.');
    }
}
