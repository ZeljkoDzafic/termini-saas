<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database\TstzRangeCast;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06. AGENTS.md pravilo #8: hitni kontakt (contact_phone) se prikazuje
 * prije bilo kakvog booking koraka — to je odgovornost prezentacionog sloja, ne modela.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property string|null $provider_id
 * @property TimeRange $slot
 * @property bool $walk_in_only
 * @property string|null $contact_phone
 * @property bool $published
 * @property array<string, mixed> $note
 * @property CarbonImmutable $created_at
 * @property-read Location|null $location
 * @property-read Provider|null $provider
 * @property-read Organization|null $organization
 */
class EmergencyDutyShift extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'provider_id',
        'slot',
        'walk_in_only',
        'contact_phone',
        'published',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'slot' => TstzRangeCast::class,
            'walk_in_only' => 'boolean',
            'published' => 'boolean',
            'note' => 'array',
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
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
