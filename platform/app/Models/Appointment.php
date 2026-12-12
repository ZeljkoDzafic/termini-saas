<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Support\Database\TstzRangeCast;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * db/schema.sql sekcija 06. Ustav §5: termin se ne potvrdjuje bez rezervacije svih obaveznih
 * resursa — ta provjera je posao booking transakcije (domenski sloj), ne ovog modela.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property string|null $patient_identity_id
 * @property string|null $provider_id
 * @property string|null $service_id
 * @property TimeRange $slot
 * @property AppointmentStatus $status
 * @property string $source
 * @property array<string, mixed>|null $triage_summary
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $patient_confirmed_at
 * @property int $reschedule_count
 * @property string|null $booking_link_id
 * @property string|null $client_package_id
 * @property string|null $service_variant_id
 * @property string|null $series_id
 * @property bool $series_exception
 * @property array<string, string>|null $utm
 * @property-read Location|null $location
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Provider|null $provider
 * @property-read Service|null $service
 * @property-read Collection<int, AppointmentResource> $resources
 * @property-read Collection<int, ProviderBusyInterval> $busyIntervals
 * @property-read Collection<int, Review> $reviews
 * @property-read Collection<int, Invoice> $invoices
 * @property-read Organization|null $organization
 * @property-read TableReservation|null $tableReservation
 */
class Appointment extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'patient_identity_id',
        'provider_id',
        'service_id',
        'service_variant_id',
        'slot',
        'status',
        'source',
        'triage_summary',
        'series_id',
        'series_exception',
    ];

    protected function casts(): array
    {
        return [
            'slot' => TstzRangeCast::class,
            'status' => AppointmentStatus::class,
            'triage_summary' => 'array',
            'created_at' => 'immutable_datetime',
            'patient_confirmed_at' => 'immutable_datetime',
            'reschedule_count' => 'integer',
            'series_exception' => 'boolean',
            'utm' => 'array',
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
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return HasMany<AppointmentResource, $this>
     */
    public function resources(): HasMany
    {
        return $this->hasMany(AppointmentResource::class);
    }

    /**
     * Podaci rezervacije stola (spec 006); samo termini koji su rezervacija stola ih imaju.
     *
     * @return HasOne<TableReservation, $this>
     */
    public function tableReservation(): HasOne
    {
        return $this->hasOne(TableReservation::class);
    }

    /**
     * Polaznici grupnog termina (ADR T-0001 korak 4); individualni termin ih nema.
     *
     * @return HasMany<AppointmentAttendee, $this>
     */
    public function attendees(): HasMany
    {
        return $this->hasMany(AppointmentAttendee::class);
    }

    /**
     * @return HasMany<ProviderBusyInterval, $this>
     */
    public function busyIntervals(): HasMany
    {
        return $this->hasMany(ProviderBusyInterval::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
