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
 * db/schema.sql sekcija 04. Negativan interval nad resursom; EXCLUDE USING gist u bazi
 * sprjecava preklapanje blokada istog resursa (booking transakcija, ne ovaj model).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $resource_id
 * @property TimeRange $slot
 * @property string|null $reason
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read \App\Models\Resource|null $resource
 * @property-read User|null $createdBy
 * @property-read Organization|null $organization
 */
class ResourceBlock extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'resource_id',
        'slot',
        'reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'slot' => TstzRangeCast::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<\App\Models\Resource, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
