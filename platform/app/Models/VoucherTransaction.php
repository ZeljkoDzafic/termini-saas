<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 09 (voucher_transactions): dnevnik bona, SAMO DOPISIVANJE (trigger odbija
 * UPDATE i DELETE). `amount` je predznacena promjena salda (+ izdavanje, - iskoristenje/istek).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $voucher_id
 * @property string $type
 * @property string $amount
 * @property string $balance_after
 * @property string|null $invoice_id
 * @property string|null $payment_id
 * @property string|null $note
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 * @property-read Voucher|null $voucher
 * @property-read Organization|null $organization
 */
class VoucherTransaction extends Model
{
    use BelongsToTenant, HasUuids;

    public const array TYPES = ['issue', 'redeem', 'expire', 'cancel'];

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'voucher_id', 'type', 'amount', 'balance_after', 'invoice_id', 'payment_id', 'note', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Voucher, $this>
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }
}
