<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06 (calendar_connections): veza pruzaoca sa vanjskim kalendarom (Google). OAuth tokeni su sifrovani; nikad se ne loguju.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $provider_id
 * @property string $kind
 * @property string $external_calendar_id
 * @property mixed $access_token_enc
 * @property mixed $refresh_token_enc
 * @property CarbonImmutable|null $token_expires_at
 * @property bool $push_enabled
 * @property bool $pull_enabled
 * @property string $status
 * @property CarbonImmutable|null $last_synced_at
 * @property string|null $last_error
 * @property CarbonImmutable $created_at
 * @property-read Provider|null $provider
 */
class CalendarConnection extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'provider_id', 'kind', 'external_calendar_id', 'access_token_enc', 'refresh_token_enc', 'token_expires_at', 'push_enabled', 'pull_enabled', 'status', 'last_synced_at', 'last_error'];

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'immutable_datetime',
            'push_enabled' => 'boolean',
            'pull_enabled' => 'boolean',
            'last_synced_at' => 'immutable_datetime',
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
}
