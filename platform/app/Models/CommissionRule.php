<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql (commission_rules): provizija osoblja (posto od uplata ili fiksno po zavrsenom terminu),
 * po osoblju i/ili usluzi; NULL = sva. Najspecificnije pravilo pobjedjuje (CommissionCalculator).
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $provider_id
 * @property string|null $service_id
 * @property string $type
 * @property string $value
 * @property bool $active
 * @property CarbonImmutable $created_at
 * @property-read Provider|null $provider
 * @property-read Service|null $service
 */
class CommissionRule extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'provider_id', 'service_id', 'type', 'value', 'active'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'active' => 'boolean',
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
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
