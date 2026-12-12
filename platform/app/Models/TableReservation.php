<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Spec 006: podaci rezervacije stola uz `appointments` red (1:1). Napomena i e-mail su sifrovani.
 *
 * @property string $appointment_id
 * @property string $organization_id
 * @property string $location_id
 * @property string|null $shift_id
 * @property int $party_size
 * @property string $channel
 * @property string|null $occasion
 * @property string|null $notes_enc
 * @property string|null $guest_email_enc
 * @property string $language
 * @property bool $overbooked
 * @property CarbonImmutable|null $arrived_at
 * @property CarbonImmutable|null $seated_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $confirmation_sent_at
 * @property CarbonImmutable|null $reminder_sent_at
 * @property CarbonImmutable $created_at
 * @property-read Appointment|null $appointment
 */
class TableReservation extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'appointment_id';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'appointment_id',
        'organization_id',
        'location_id',
        'shift_id',
        'party_size',
        'channel',
        'occasion',
        'notes_enc',
        'guest_email_enc',
        'language',
        'overbooked',
        'arrived_at',
        'seated_at',
        'finished_at',
        'confirmation_sent_at',
        'reminder_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'party_size' => 'integer',
            'overbooked' => 'boolean',
            'arrived_at' => 'immutable_datetime',
            'seated_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'confirmation_sent_at' => 'immutable_datetime',
            'reminder_sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
