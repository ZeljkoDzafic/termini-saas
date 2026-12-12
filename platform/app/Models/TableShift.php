<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Spec 006: smjena (rucak, vecera) za dan u sedmici; prva rezervacija od `starts_at`, zadnja od `last_seating_at`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property int $weekday
 * @property string $name
 * @property string $starts_at
 * @property string $last_seating_at
 * @property string $ends_at
 * @property int|null $max_covers
 * @property bool $active
 * @property string|null $preset_key
 */
class TableShift extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'weekday',
        'name',
        'starts_at',
        'last_seating_at',
        'ends_at',
        'max_covers',
        'active',
        'preset_key',
    ];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'max_covers' => 'integer',
            'active' => 'boolean',
        ];
    }
}
