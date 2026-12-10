<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Support\Database\TstzRangeCast;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 09.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $plan_code
 * @property SubscriptionStatus $status
 * @property int $seats
 * @property TimeRange|null $current_period
 * @property string|null $provider
 * @property string|null $provider_reference
 * @property CarbonImmutable $created_at
 * @property-read Organization|null $organization
 */
class Subscription extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'plan_code',
        'status',
        'seats',
        'current_period',
        'provider',
        'provider_reference',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'seats' => 'integer',
            'current_period' => TstzRangeCast::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
