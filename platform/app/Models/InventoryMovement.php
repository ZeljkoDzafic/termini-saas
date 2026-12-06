<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 10 (inventory_movements): dnevnik samo za dopisivanje.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $item_id
 * @property string $type
 * @property string $quantity
 * @property string $balance_after
 * @property string|null $lot_number
 * @property CarbonImmutable|null $expires_on
 * @property string|null $unit_cost
 * @property string|null $note
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 * @property-read InventoryItem|null $item
 */
class InventoryMovement extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'item_id', 'type', 'quantity', 'balance_after', 'lot_number', 'expires_on', 'unit_cost', 'note', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'expires_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }
}
