<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database\TstzRangeCast;
use App\Support\Database\Values\TimeRange;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06. Bez organization_id (izvedivo preko appointment_id/resource_id);
 * EXCLUDE USING gist u bazi sprjecava dvostruku rezervaciju istog resursa (Ustav §5).
 *
 * @property string $id
 * @property string $appointment_id
 * @property string $resource_id
 * @property TimeRange $slot
 * @property bool $active
 * @property-read Appointment|null $appointment
 * @property-read \App\Models\Resource|null $resource
 */
class AppointmentResource extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'appointment_id',
        'resource_id',
        'slot',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'slot' => TstzRangeCast::class,
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<\App\Models\Resource, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }
}
