<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PriceType;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 09.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $service_id
 * @property string $name
 * @property PriceType $price_type
 * @property string|null $amount_min
 * @property string|null $amount_max
 * @property string $currency
 * @property bool $active
 * @property CarbonImmutable $created_at
 * @property-read Service|null $service
 * @property-read Organization|null $organization
 */
class PriceItem extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'service_id',
        'name',
        'price_type',
        'amount_min',
        'amount_max',
        'currency',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'price_type' => PriceType::class,
            'amount_min' => 'decimal:2',
            'amount_max' => 'decimal:2',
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
