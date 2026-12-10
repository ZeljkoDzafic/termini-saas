<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * API kljuc biznisa (port iz dental-saas PX-43). U bazi je samo SHA-256 tajne; tajna se prikazuje jednom pri
 * izdavanju. Kljuc je vezan za JEDNU biznis i skup dozvola (`scopes`).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $prefix
 * @property string $key_hash
 * @property list<string> $scopes
 * @property int $rate_limit_per_minute
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $created_by_user_id
 * @property string|null $rotated_from_id
 * @property CarbonImmutable $created_at
 */
class ApiKey extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $hidden = ['key_hash'];

    /** @var list<string> */
    protected $fillable = [
        'id', 'organization_id', 'name', 'prefix', 'key_hash', 'scopes', 'rate_limit_per_minute',
        'expires_at', 'last_used_at', 'revoked_at', 'created_by_user_id', 'rotated_from_id', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'rate_limit_per_minute' => 'integer',
            'expires_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function isActive(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->revoked_at === null && $this->expires_at->greaterThan($now);
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
