<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
 * @property int $visit_count
 * @property CarbonImmutable|null $last_visit_at
 * @property int $no_show_count
 * @property CarbonImmutable|null $last_no_show_at
 * @property int $loyalty_points
 * @property bool $marketing_opt_in
 * @property CarbonImmutable|null $marketing_opt_in_at
 * @property bool $online_booking_blocked
 * @property string|null $booking_block_reason
 * @property int|null $birthday_greeted_year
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
        'marketing_opt_in',
        'marketing_opt_in_at',
        'online_booking_blocked',
        'booking_block_reason',
    ];

    protected function casts(): array
    {
        return [
            'alerts_summary' => 'array',
            'anamnesis_reviewed_at' => 'immutable_datetime',
            'visit_count' => 'integer',
            'last_visit_at' => 'immutable_datetime',
            'no_show_count' => 'integer',
            'last_no_show_at' => 'immutable_datetime',
            'loyalty_points' => 'integer',
            'marketing_opt_in' => 'boolean',
            'marketing_opt_in_at' => 'immutable_datetime',
            'online_booking_blocked' => 'boolean',
            'birthday_greeted_year' => 'integer',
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
     * @return HasMany<ClientNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(ClientNote::class, 'patient_identity_id', 'patient_identity_id')->orderByDesc('pinned')->orderByDesc('created_at');
    }

    /**
     * @return HasMany<LoyaltyLedgerEntry, $this>
     */
    public function loyaltyEntries(): HasMany
    {
        return $this->hasMany(LoyaltyLedgerEntry::class, 'patient_identity_id', 'patient_identity_id')->orderByDesc('created_at');
    }

    /**
     * @return HasMany<ClientTagAssignment, $this>
     */
    public function tagAssignments(): HasMany
    {
        return $this->hasMany(ClientTagAssignment::class, 'patient_identity_id', 'patient_identity_id');
    }

    /** Anamneza nikad pregledana ili starija od godinu dana. */
    public function anamnesisStale(): bool
    {
        return $this->anamnesis_reviewed_at === null || $this->anamnesis_reviewed_at->lessThan(CarbonImmutable::now()->subYear());
    }
}
