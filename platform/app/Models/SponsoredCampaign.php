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
 * db/schema.sql sekcija 08. Sponzorisan rezultat mora biti oznacen disclosure_label svuda gdje
 * se prikazuje (vidi napomena u schema.sql) — odgovornost prezentacionog sloja.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $location_id
 * @property string|null $budget
 * @property TimeRange $period
 * @property bool $active
 * @property string $disclosure_label
 * @property CarbonImmutable $created_at
 * @property-read Location|null $location
 * @property-read Organization|null $organization
 */
class SponsoredCampaign extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'budget',
        'period',
        'active',
        'disclosure_label',
    ];

    protected function casts(): array
    {
        return [
            'budget' => 'decimal:2',
            'period' => TstzRangeCast::class,
            'active' => 'boolean',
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
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
