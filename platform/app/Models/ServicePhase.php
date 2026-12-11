<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql (service_phases): faza usluge, `active` (osoblje radi) ili `passive` (osoblje je slobodno, resurs zauzet).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $service_id
 * @property int $position
 * @property string $kind
 * @property int $duration_min
 * @property CarbonImmutable $created_at
 * @property-read Service|null $service
 */
class ServicePhase extends Model
{
    use BelongsToTenant, HasUuids;

    public const string ACTIVE = 'active';

    public const string PASSIVE = 'passive';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'service_id', 'position', 'kind', 'duration_min'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'duration_min' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
