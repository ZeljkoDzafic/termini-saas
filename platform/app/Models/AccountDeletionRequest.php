<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zahtjev za brisanje naloga sa grace periodom (migracija 000080). GLOBALNA tabela: nalog nije
 * tenant podatak, pa nema organization_id ni RLS. Stanja: awaiting_confirmation (link poslat) ->
 * scheduled (potvrdjeno POST-om, ceka kraj grace perioda) -> completed | cancelled | blocked.
 *
 * @property string $id
 * @property string $user_id
 * @property string $kind
 * @property string $source
 * @property string $status
 * @property string|null $email_hash
 * @property string|null $blocked_reason
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $scheduled_for
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $completed_at
 * @property-read User $user
 */
class AccountDeletionRequest extends Model
{
    use HasUuids;

    public const string AWAITING = 'awaiting_confirmation';

    public const string SCHEDULED = 'scheduled';

    public const string CANCELLED = 'cancelled';

    public const string COMPLETED = 'completed';

    public const string BLOCKED = 'blocked';

    public const string KIND_CLIENT = 'client';

    public const string KIND_STAFF = 'staff';

    public const string KIND_OWNER = 'owner';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'kind',
        'source',
        'status',
        'email_hash',
        'blocked_reason',
        'requested_at',
        'confirmed_at',
        'scheduled_for',
        'cancelled_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'scheduled_for' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
