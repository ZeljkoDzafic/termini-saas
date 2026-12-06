<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06. AGENTS.md pravilo #6 / Ustav §7: namjerno bez patient_identity_id
 * i bez koordinata pacijenta — koordinate pretrage se koriste samo u trenutku upita i ne
 * persistuju se. Bez organization_id: log prati hitno rutiranje prije izbora ordinacije.
 *
 * @property string $id
 * @property CarbonImmutable $occurred_at
 * @property string|null $requested_language
 * @property string|null $radius_km
 * @property int|null $results_count
 * @property string|null $served_location_id
 * @property bool $red_flag
 * @property string|null $outcome
 * @property array<string, mixed> $context
 * @property-read Location|null $servedLocation
 */
class EmergencyRoutingLog extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'occurred_at',
        'requested_language',
        'radius_km',
        'results_count',
        'served_location_id',
        'red_flag',
        'outcome',
        'context',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'radius_km' => 'decimal:2',
            'results_count' => 'integer',
            'red_flag' => 'boolean',
            'context' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function servedLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'served_location_id');
    }
}
