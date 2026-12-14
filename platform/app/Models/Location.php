<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GeocodeStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 02. Koordinate su javni podatak izveden iz javne adrese (vidi
 * data-model.md "Geo podaci i privatnost") — za razliku od koordinata pacijenta, ove SE
 * persistuju.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string|null $description
 * @property string $timezone
 * @property array<string, mixed> $address
 * @property bool $active
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $city
 * @property string|null $municipality
 * @property string|null $postal_code
 * @property string|null $country_code
 * @property string|null $subdivision_code
 * @property string|null $street
 * @property GeocodeStatus $geocode_status
 * @property CarbonImmutable|null $geocoded_at
 * @property string|null $public_slug
 * @property bool $public_listed
 * @property int $patient_cancel_notice_hours
 * @property int $booking_min_notice_minutes
 * @property int $booking_max_advance_days
 * @property int|null $max_bookings_per_day
 * @property bool $patient_self_cancel
 * @property bool $patient_self_reschedule
 * @property int $patient_reschedule_notice_hours
 * @property int $patient_max_reschedules
 * @property int $deposit_hold_minutes
 * @property list<string> $widget_origins
 * @property bool $table_booking_enabled
 * @property string|null $google_review_url
 * @property-read Collection<int, LocationLanguage> $languages
 * @property-read Collection<int, LocationOpeningHour> $openingHours
 * @property-read Collection<int, LocationClosure> $closures
 * @property-read Collection<int, LocationClosure> $substituteForClosures
 * @property-read Collection<int, ProviderEngagement> $providerEngagements
 * @property-read Collection<int, EngagementSchedule> $engagementSchedules
 * @property-read Collection<int, \App\Models\Resource> $resources
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, WaitlistEntry> $waitlistEntries
 * @property-read Collection<int, PublicProfile> $publicProfiles
 * @property-read Collection<int, SponsoredCampaign> $sponsoredCampaigns
 * @property-read Organization|null $organization
 */
class Location extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * T801: izmjena javne adrese resetuje `geocode_status` na `pending`, tako da lokacija
     * ispadne iz geo pretrage (partial index `idx_locations_geo` traži `geocode_status =
     * 'geocoded'`) dok je GeocodingService ponovo ne geokodira. Hook je namjerno u modelu (ne u
     * AppServiceProvider observer registraciji) da važi za SVAKI Eloquent put izmjene adrese —
     * Filament formu, servis, komandu — bez dodatnog ožičenja.
     *
     * Pravila preslikavaju GeocodingService::markAddressChanged():
     *  - `manual` status se NIKAD ne prepisuje (ručno korigovan pin preživljava izmjenu adrese,
     *    DIRECTORY-GEO.md) — ManualPinCorrection je jedini ulaz u `manual`;
     *  - eksplicitna izmjena `geocode_status` u istom save-u (GeocodingService postavlja
     *    geocoded/failed/pending kroz forceFill) ima prednost — hook je tada no-op da ne bi
     *    poništio upravo izračunat status;
     *  - adresna polja su ista koja GeocodingService šalje geokoderu (ulica/grad/poštanski
     *    broj/država); `address` jsonb je slobodna forma i ne učestvuje u geokodiranju.
     */
    protected static function booted(): void
    {
        static::updating(static function (self $location): void {
            if ($location->isDirty('geocode_status')) {
                return;
            }

            if ($location->geocode_status === GeocodeStatus::Manual) {
                return;
            }

            if ($location->isDirty(['street', 'city', 'postal_code', 'country_code'])) {
                $location->geocode_status = GeocodeStatus::Pending;
            }
        });
    }

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'description',
        'name',
        'timezone',
        'address',
        'active',
        'latitude',
        'longitude',
        'city',
        'geo_city_id',
        'municipality',
        'postal_code',
        'country_code',
        // Migracija 0001_01_01_000016 grupa 4: entitetska/regionalna podjela (BA-BIH/BA-SRP/
        // BA-BRC za BiH). Bez ovoga u $fillable Filament forma i servisi bi TIHO odbacili
        // vrijednost, a fiskalizacija i entitetski praznici je oboje citaju.
        'subdivision_code',
        'street',
        'geocode_status',
        'geocoded_at',
        'public_slug',
        'public_listed',
        'patient_cancel_notice_hours',
        'booking_min_notice_minutes',
        'booking_max_advance_days',
        'max_bookings_per_day',
        'patient_self_cancel',
        'patient_self_reschedule',
        'patient_reschedule_notice_hours',
        'patient_max_reschedules',
        'deposit_hold_minutes',
        'widget_origins',
        'table_booking_enabled',
        'google_review_url',
    ];

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'active' => 'boolean',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'geocode_status' => GeocodeStatus::class,
            'geocoded_at' => 'immutable_datetime',
            'public_listed' => 'boolean',
            'patient_cancel_notice_hours' => 'integer',
            'booking_min_notice_minutes' => 'integer',
            'booking_max_advance_days' => 'integer',
            'max_bookings_per_day' => 'integer',
            'patient_self_cancel' => 'boolean',
            'patient_self_reschedule' => 'boolean',
            'patient_reschedule_notice_hours' => 'integer',
            'patient_max_reschedules' => 'integer',
            'deposit_hold_minutes' => 'integer',
            'widget_origins' => 'array',
            'table_booking_enabled' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LocationLanguage, $this>
     */
    public function languages(): HasMany
    {
        return $this->hasMany(LocationLanguage::class);
    }

    /**
     * @return HasMany<LocationOpeningHour, $this>
     */
    public function openingHours(): HasMany
    {
        return $this->hasMany(LocationOpeningHour::class);
    }

    /**
     * @return HasMany<LocationClosure, $this>
     */
    public function closures(): HasMany
    {
        return $this->hasMany(LocationClosure::class);
    }

    /**
     * @return HasMany<LocationClosure, $this>
     */
    public function substituteForClosures(): HasMany
    {
        return $this->hasMany(LocationClosure::class, 'substitute_location_id');
    }

    /**
     * @return HasMany<ProviderEngagement, $this>
     */
    public function providerEngagements(): HasMany
    {
        return $this->hasMany(ProviderEngagement::class);
    }

    /**
     * @return HasMany<EngagementSchedule, $this>
     */
    public function engagementSchedules(): HasMany
    {
        return $this->hasMany(EngagementSchedule::class);
    }

    /**
     * @return HasMany<\App\Models\Resource, $this>
     */
    public function resources(): HasMany
    {
        return $this->hasMany(Resource::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<WaitlistEntry, $this>
     */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /**
     * @return HasMany<PublicProfile, $this>
     */
    public function publicProfiles(): HasMany
    {
        return $this->hasMany(PublicProfile::class);
    }

    /**
     * @return HasMany<SponsoredCampaign, $this>
     */
    public function sponsoredCampaigns(): HasMany
    {
        return $this->hasMany(SponsoredCampaign::class);
    }
}
