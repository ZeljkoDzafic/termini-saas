<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 08.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $location_id
 * @property array<string, mixed> $headline
 * @property array<string, mixed> $description
 * @property list<mixed> $gallery
 * @property bool $published
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable $created_at
 * @property-read Location|null $location
 * @property-read Organization|null $organization
 */
class PublicProfile extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'headline',
        'description',
        'gallery',
        'published',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'headline' => 'array',
            'description' => 'array',
            'gallery' => 'array',
            'published' => 'boolean',
            'verified_at' => 'immutable_datetime',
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
}
