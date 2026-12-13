<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Spec 006: sto; vezan za red u `resources` (resource_type = table) cija je rezervacija zasticena EXCLUDE ogranicenjem.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property string $area_id
 * @property string $resource_id
 * @property string $label
 * @property int $capacity_min
 * @property int $capacity_max
 * @property bool $combinable
 * @property bool $active
 * @property int $position
 * @property int|null $grid_x
 * @property int|null $grid_y
 * @property string|null $preset_key
 * @property-read DiningArea|null $area
 */
class DiningTable extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'area_id',
        'resource_id',
        'label',
        'capacity_min',
        'capacity_max',
        'combinable',
        'active',
        'position',
        'grid_x',
        'grid_y',
        'preset_key',
    ];

    /**
     * Prirodan redoslijed oznaka za prikaz (S2 prije S10): slovni dio, pa broj, pa cijela oznaka. Samo za prikaz; dodjela stola ne zavisi od ovog redoslijeda.
     *
     * @param  Builder<DiningTable>  $query
     * @return Builder<DiningTable>
     */
    public function scopeNaturalLabelOrder(Builder $query): Builder
    {
        return $query
            ->orderByRaw("regexp_replace(label, '[0-9]+', '', 'g')")
            ->orderByRaw("COALESCE(NULLIF(substring(label from '[0-9]{1,9}'), '')::bigint, 0)")
            ->orderBy('label');
    }

    protected function casts(): array
    {
        return [
            'capacity_min' => 'integer',
            'capacity_max' => 'integer',
            'combinable' => 'boolean',
            'active' => 'boolean',
            'position' => 'integer',
            'grid_x' => 'integer',
            'grid_y' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<DiningArea, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(DiningArea::class, 'area_id');
    }

    /**
     * @return BelongsTo<\App\Models\Resource, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Resource::class);
    }
}
