<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 09 (invoice_installments).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $invoice_id
 * @property int $sequence
 * @property CarbonImmutable $due_on
 * @property string $amount
 * @property CarbonImmutable $created_at
 * @property-read Invoice|null $invoice
 * @property-read Organization|null $organization
 */
class InvoiceInstallment extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'invoice_id', 'sequence', 'due_on', 'amount'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'due_on' => 'immutable_date',
            'amount' => 'decimal:2',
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
