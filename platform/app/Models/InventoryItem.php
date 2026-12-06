<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 10 (inventory_items). `quantity` mijenja ISKLJUCIVO InventoryService.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $location_id
 * @property string $name
 * @property string $category
 * @property string $unit
 * @property string|null $sku
 * @property string|null $supplier
 * @property string $min_quantity
 * @property string $quantity
 * @property string|null $unit_cost
 * @property bool $active
 * @property CarbonImmutable $created_at
 */
class InventoryItem extends Model
{
    use BelongsToTenant, HasUuids;

    public const array CATEGORIES = ['consumable', 'material', 'anesthetic', 'instrument', 'disinfection', 'protective', 'lab', 'medication', 'other'];

    public const array UNITS = ['pcs', 'box', 'pack', 'ml', 'g', 'carpule', 'syringe', 'pair'];

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'location_id', 'name', 'category', 'unit', 'sku', 'supplier', 'min_quantity', 'unit_cost', 'active'];

    protected function casts(): array
    {
        return [
            'min_quantity' => 'decimal:2',
            'quantity' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'active' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function isLow(): bool
    {
        return (float) $this->quantity <= (float) $this->min_quantity;
    }

    /**
     * @return HasMany<InventoryMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'item_id');
    }
}
