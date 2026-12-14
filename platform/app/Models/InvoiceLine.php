<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stavka fakture (stavka cjenovnika, kolicina, iznos). Postoji da bi se za fiskalni racun mogao
 * odrediti kod i naziv usluge iz kataloga; ne nosi klinicki sadrzaj.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $invoice_id
 * @property string $price_item_id
 * @property string $quantity
 * @property string $unit_amount
 * @property CarbonImmutable $created_at
 */
class InvoiceLine extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'invoice_id', 'price_item_id', 'quantity', 'unit_amount'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_amount' => 'decimal:2',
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

    /**
     * @return BelongsTo<PriceItem, $this>
     */
    public function priceItem(): BelongsTo
    {
        return $this->belongsTo(PriceItem::class);
    }
}
