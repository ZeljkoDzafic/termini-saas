<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql (service_variants): varijanta usluge sa vlastitim trajanjem i opcionom cijenom (ADR T-0001 korak 1).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $service_id
 * @property string $name
 * @property int $duration_min
 * @property string|null $price_amount
 * @property int $position
 * @property bool $active
 * @property CarbonImmutable $created_at
 * @property-read Service|null $service
 */
class ServiceVariant extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'service_id', 'name', 'duration_min', 'price_amount', 'position', 'active'];

    protected function casts(): array
    {
        return [
            'duration_min' => 'integer',
            'price_amount' => 'decimal:2',
            'position' => 'integer',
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
