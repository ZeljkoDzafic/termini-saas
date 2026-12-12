<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Spec 006: trajanje boravka za raspon velicine drustva.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property int $party_min
 * @property int $party_max
 * @property int $duration_min
 * @property string|null $preset_key
 */
class TableDwellRule extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'party_min',
        'party_max',
        'duration_min',
        'preset_key',
    ];

    protected function casts(): array
    {
        return [
            'party_min' => 'integer',
            'party_max' => 'integer',
            'duration_min' => 'integer',
        ];
    }
}
