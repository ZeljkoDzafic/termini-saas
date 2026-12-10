<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ResourceType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 04 — stolica/soba/oprema. Ustav §5 (booking po stvarnom kapacitetu):
 * termin se ne potvrdjuje bez rezervacije obaveznih resursa.
 *
 * @property string $id
 * @property string|null $preset_key
 * @property string $organization_id
 * @property string $location_id
 * @property ResourceType $resource_type
 * @property string $name
 * @property list<string> $capabilities
 * @property bool $active
 * @property-read Location|null $location
 * @property-read Collection<int, ResourceBlock> $blocks
 * @property-read Collection<int, AppointmentResource> $appointmentResources
 * @property-read Organization|null $organization
 */
class Resource extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'resource_type',
        'name',
        'capabilities',
        'active',
        'preset_key',
    ];

    protected function casts(): array
    {
        return [
            'resource_type' => ResourceType::class,
            'capabilities' => 'array',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return HasMany<ResourceBlock, $this>
     */
    public function blocks(): HasMany
    {
        return $this->hasMany(ResourceBlock::class);
    }

    /**
     * @return HasMany<AppointmentResource, $this>
     */
    public function appointmentResources(): HasMany
    {
        return $this->hasMany(AppointmentResource::class);
    }
}
