<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql (appointment_attendees): polaznik grupnog termina (ADR T-0001 korak 4).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $appointment_id
 * @property string $patient_identity_id
 * @property string $status
 * @property CarbonImmutable $created_at
 * @property-read Appointment|null $appointment
 */
class AppointmentAttendee extends Model
{
    use BelongsToTenant, HasUuids;

    public const string BOOKED = 'booked';

    /** Mjesto je drzano do uplate depozita (racuna se u popunjenost, bez podsjetnika). */
    public const string PENDING_DEPOSIT = 'pending_deposit';

    public const string CANCELLED = 'cancelled';

    public const string NO_SHOW = 'no_show';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'appointment_id', 'patient_identity_id', 'status'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
