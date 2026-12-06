<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 02. Namjerno BEZ BelongsToTenant iako ima organization_id: ova tabela
 * se koristi da se UTVRDI koji je tenant kontekst aktivan za korisnika (login/switch-org tok).
 * Da ima tenant scope, upit "koje organizacije korisnik ima" ne bi bio moguc prije nego je
 * kontekst vec postavljen — kruzna zavisnost. Autorizacija clanstva ide kroz policy sloj.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property string $role
 * @property list<string> $permissions
 * @property CarbonImmutable $active_from
 * @property CarbonImmutable|null $active_until
 * @property-read Organization|null $organization
 * @property-read User|null $user
 */
class OrganizationMembership extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'user_id',
        'role',
        'permissions',
        'active_from',
        'active_until',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'active_from' => 'immutable_date',
            'active_until' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
