<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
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
 * @property string $invoice_id
 * @property string $amount
 * @property string $currency
 * @property PaymentMethod $method
 * @property PaymentStatus $status
 * @property CarbonImmutable|null $paid_at
 * @property string|null $provider_reference
 * @property CarbonImmutable $created_at
 * @property-read Invoice|null $invoice
 * @property-read Organization|null $organization
 */
class Payment extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'invoice_id',
        'amount',
        'currency',
        'method',
        'status',
        'paid_at',
        'provider_reference',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'paid_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
