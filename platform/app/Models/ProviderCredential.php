<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CredentialType;
use App\Enums\VerificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 02.
 *
 * @property string $id
 * @property string $provider_id
 * @property CredentialType $credential_type
 * @property string $title
 * @property string|null $issuer
 * @property CarbonImmutable|null $issued_on
 * @property CarbonImmutable|null $expires_on
 * @property VerificationStatus $verification_status
 * @property string|null $evidence_object_key
 * @property bool $public
 * @property-read Provider|null $provider
 */
class ProviderCredential extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'provider_id',
        'credential_type',
        'title',
        'issuer',
        'issued_on',
        'expires_on',
        'verification_status',
        'evidence_object_key',
        'public',
    ];

    protected function casts(): array
    {
        return [
            'credential_type' => CredentialType::class,
            'issued_on' => 'immutable_date',
            'expires_on' => 'immutable_date',
            'verification_status' => VerificationStatus::class,
            'public' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
