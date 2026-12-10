<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VoucherStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 09 (vouchers): poklon bon sa kodom i saldom. `balance` mijenja ISKLJUCIVO
 * VoucherService (pod zakljucavanjem reda), uz red u dnevniku voucher_transactions.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $code
 * @property string $initial_amount
 * @property string $balance
 * @property string $currency
 * @property VoucherStatus $status
 * @property CarbonImmutable|null $expires_at
 * @property string|null $recipient_name
 * @property string|null $buyer_patient_identity_id
 * @property string|null $note
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, VoucherTransaction> $transactions
 * @property-read Organization|null $organization
 */
class Voucher extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'code',
        'initial_amount',
        'balance',
        'currency',
        'status',
        'expires_at',
        'recipient_name',
        'buyer_patient_identity_id',
        'note',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'initial_amount' => 'decimal:2',
            'balance' => 'decimal:2',
            'status' => VoucherStatus::class,
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<VoucherTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(VoucherTransaction::class)->orderBy('created_at')->orderBy('balance_after', 'desc');
    }
}
