<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database\TstzRangeCast;
use App\Support\Database\Values\TimeRange;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06. Bez organization_id (provider je globalan); EXCLUDE USING gist
 * sprjecava preklapanje zauzeca istog stomatologa (Ustav §5).
 *
 * @property string $id
 * @property string $provider_id
 * @property string|null $appointment_id
 * @property TimeRange $slot
 * @property bool $active
 * @property-read Provider|null $provider
 * @property-read Appointment|null $appointment
 */
class ProviderBusyInterval extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'provider_id',
        'appointment_id',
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
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
