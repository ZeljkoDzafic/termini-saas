<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClientPackageStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 09 (client_packages): paket prodan klijentu. `sessions_remaining` mijenja
 * ISKLJUCIVO PackageService (pod zakljucavanjem reda), uz red u dnevniku package_redemptions.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $service_package_id
 * @property string $patient_identity_id
 * @property string|null $service_id
 * @property string $name
 * @property int $sessions_total
 * @property int $sessions_remaining
 * @property string $session_value
 * @property string $currency
 * @property ClientPackageStatus $status
 * @property CarbonImmutable|null $expires_at
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read ServicePackage|null $servicePackage
 * @property-read Collection<int, PackageRedemption> $redemptions
 * @property-read Organization|null $organization
 */
class ClientPackage extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'service_package_id',
        'patient_identity_id',
        'service_id',
        'name',
        'sessions_total',
        'sessions_remaining',
        'session_value',
        'currency',
        'status',
        'expires_at',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'sessions_total' => 'integer',
            'sessions_remaining' => 'integer',
            'session_value' => 'decimal:2',
            'status' => ClientPackageStatus::class,
            'expires_at' => 'immutable_datetime',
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
     * @return BelongsTo<ServicePackage, $this>
     */
    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class);
    }

    /**
     * @return HasMany<PackageRedemption, $this>
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PackageRedemption::class)->orderBy('created_at')->orderBy('balance_after', 'desc');
    }
}
