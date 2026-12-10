<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 09 (service_packages): ponuda paketa termina (npr. 5 termina za 200 KM).
 *
 * @property string $id
 * @property string|null $preset_key
 * @property string $organization_id
 * @property string|null $service_id
 * @property string $name
 * @property int $sessions
 * @property string $price
 * @property string $currency
 * @property int|null $validity_days
 * @property bool $active
 * @property CarbonImmutable $created_at
 * @property-read Service|null $service
 * @property-read Organization|null $organization
 */
class ServicePackage extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'service_id', 'name', 'sessions', 'price', 'currency', 'validity_days', 'active', 'preset_key'];

    protected function casts(): array
    {
        return [
            'sessions' => 'integer',
            'price' => 'decimal:2',
            'validity_days' => 'integer',
            'active' => 'boolean',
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
