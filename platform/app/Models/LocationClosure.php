<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClosureType;
use App\Support\Database\TstzRangeCast;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 03. Negativan interval dostupnosti. Ustav pravilo #9 (AGENTS.md):
 * zatvaranje nikad tiho ne otkazuje potvrdjene termine — pogodjeni termini traze eksplicitnu
 * akciju, sto implementira domenski sloj, ne ovaj model.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $location_id
 * @property ClosureType $closure_type
 * @property TimeRange $period
 * @property array<string, mixed> $public_message
 * @property bool $blocks_booking
 * @property bool $published
 * @property string|null $substitute_location_id
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Location|null $location
 * @property-read Location|null $substituteLocation
 * @property-read User|null $createdBy
 * @property-read Organization|null $organization
 */
class LocationClosure extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'closure_type',
        'period',
        'public_message',
        'blocks_booking',
        'published',
        'substitute_location_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'closure_type' => ClosureType::class,
            'period' => TstzRangeCast::class,
            'public_message' => 'array',
            'blocks_booking' => 'boolean',
            'published' => 'boolean',
            'created_at' => 'immutable_datetime',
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
     * @return BelongsTo<Location, $this>
     */
    public function substituteLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'substitute_location_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
