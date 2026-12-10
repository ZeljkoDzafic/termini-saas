<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marketinski pristanak klijenta prema jednom biznisu (port iz dental-saas PX-13/PX-32). Opoziv postavlja
 * revoked_at; red se ne brise jer je dokaz da je pristanak postojao i kada je povucen.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string $purpose
 * @property string $source
 * @property string $notice_version
 * @property string|null $recorded_by_user_id
 * @property CarbonImmutable $granted_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $revoked_by_user_id
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Organization|null $organization
 */
class MarketingConsent extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PURPOSE_BIRTHDAY = 'birthday_greeting';

    public const string PURPOSE_RECALL = 'recall';

    public const string SOURCE_PORTAL = 'patient_portal';

    public const string SOURCE_PRACTICE = 'in_practice';

    public const string SOURCE_LEGACY = 'legacy_import';

    /** Pristanak sa forme za online zakazivanje (migracija 000090). */
    public const string SOURCE_ONLINE_BOOKING = 'online_booking';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'purpose',
        'source',
        'notice_version',
        'recorded_by_user_id',
        'granted_at',
        'revoked_at',
        'revoked_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'granted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<MarketingConsent>  $query
     * @return Builder<MarketingConsent>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }
}
