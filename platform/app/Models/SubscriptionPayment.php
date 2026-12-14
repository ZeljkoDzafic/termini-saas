<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jedinstven interni zapis uplate PRETPLATE platforme, nezavisan od provajdera (docs/PAYMENTS.md). Status prelazi iskljucivo kroz
 * App\Domain\Billing\Subscriptions\SubscriptionPaymentService. `amount_minor` je NULL kad provajder potvrdi uplatu bez iznosa u dogadjaju.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $plan_code
 * @property string $driver
 * @property string $status
 * @property int|null $amount_minor
 * @property string|null $currency
 * @property string $reference_number
 * @property string|null $provider_reference
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $paid_at
 * @property string|null $confirmed_by_user_id
 * @property string|null $confirmation_note
 * @property CarbonImmutable|null $last_reminded_at
 * @property int $refunded_amount_minor
 * @property CarbonImmutable $created_at
 * @property-read Organization|null $organization
 */
class SubscriptionPayment extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PENDING = 'pending';

    public const string PAID = 'paid';

    public const string FAILED = 'failed';

    public const string CANCELLED = 'cancelled';

    public const string REFUNDED = 'refunded';

    /** @var list<string> */
    protected $fillable = [
        'organization_id', 'plan_code', 'driver', 'status', 'amount_minor', 'currency', 'reference_number', 'provider_reference',
        'due_on', 'paid_at', 'confirmed_by_user_id', 'confirmation_note', 'last_reminded_at', 'refunded_amount_minor',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'refunded_amount_minor' => 'integer',
            'due_on' => 'immutable_date',
            'paid_at' => 'immutable_datetime',
            'last_reminded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
