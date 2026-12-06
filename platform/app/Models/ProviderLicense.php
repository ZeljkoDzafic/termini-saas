<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LicenseStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 02. license_number_enc/hash su bytea (enkriptovano/hash), namjerno bez
 * castova ovdje — dekriptovanje je posao aplikacionog/domenskog sloja, ne modela.
 *
 * @property string $id
 * @property string $provider_id
 * @property string $license_type
 * @property string $license_number_enc
 * @property string $license_number_hash
 * @property string $country_code
 * @property string $regulator_name
 * @property CarbonImmutable|null $issued_on
 * @property CarbonImmutable|null $expires_on
 * @property LicenseStatus $status
 * @property string|null $evidence_object_key
 * @property string|null $verified_by
 * @property CarbonImmutable|null $verified_at
 * @property string|null $verification_note
 * @property string|null $public_number_mask
 * @property CarbonImmutable $created_at
 * @property-read Provider|null $provider
 * @property-read User|null $verifiedBy
 */
class ProviderLicense extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'provider_id',
        'license_type',
        'license_number_enc',
        'license_number_hash',
        'country_code',
        'regulator_name',
        'issued_on',
        'expires_on',
        'status',
        'evidence_object_key',
        'verified_by',
        'verified_at',
        'verification_note',
        'public_number_mask',
    ];

    protected function casts(): array
    {
        return [
            'issued_on' => 'immutable_date',
            'expires_on' => 'immutable_date',
            'status' => LicenseStatus::class,
            'verified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
