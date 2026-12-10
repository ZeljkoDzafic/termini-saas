<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AbsenceType;
use App\Enums\AbsenceVisibility;
use App\Support\Database\TstzRangeCast;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 03. organization_id je nullable (odsustvo moze biti licno, van
 * konkretnog angazmana), pa ovaj model i dalje koristi BelongsToTenant — retki redovi bez
 * organizacije jednostavno nisu vidljivi ni u jednom tenant kontekstu.
 *
 * @property string $id
 * @property string $provider_id
 * @property string|null $organization_id
 * @property AbsenceType $absence_type
 * @property TimeRange $slot
 * @property AbsenceVisibility $visibility
 * @property bool $cross_practice_shared
 * @property string|null $note
 * @property string|null $source
 * @property string|null $external_id
 * @property CarbonImmutable $created_at
 * @property-read Provider|null $provider
 * @property-read Organization|null $organization
 */
class ProviderAbsence extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'provider_id',
        'organization_id',
        'absence_type',
        'slot',
        'visibility',
        'cross_practice_shared',
        'note',
        'source',
        'external_id',
    ];

    protected function casts(): array
    {
        return [
            'absence_type' => AbsenceType::class,
            'slot' => TstzRangeCast::class,
            'visibility' => AbsenceVisibility::class,
            'cross_practice_shared' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
