<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 02 — ordinacija (tenant). Ovaj model NE koristi BelongsToTenant:
 * on je sam korijen tenant konteksta, ne referencira drugu organizaciju.
 *
 * @property string $id
 * @property string $legal_name
 * @property string $public_name
 * @property string $country_code
 * @property string|null $subdivision_code
 * @property string $status
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, OrganizationMembership> $memberships
 * @property-read Collection<int, Location> $locations
 * @property-read Collection<int, ProviderEngagement> $providerEngagements
 * @property-read Collection<int, Service> $services
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, OrganizationPatientRecord> $patientRecords
 * @property-read Collection<int, Encounter> $encounters
 * @property-read Collection<int, Subscription> $subscriptions
 * @property-read Collection<int, ConsentGrant> $consentGrantsReceived
 */
class Organization extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'legal_name',
        'public_name',
        'country_code',
        // Isti razlog kao na Location: kolona iz migracije 0001_01_01_000016 (grupa 4) je
        // fiskalna jurisdikcija, pa mora biti masovno dodjeljiva ili bi se tiho gubila.
        'subdivision_code',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<OrganizationMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMembership::class);
    }

    /**
     * @return HasMany<Location, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    /**
     * @return HasMany<ProviderEngagement, $this>
     */
    public function providerEngagements(): HasMany
    {
        return $this->hasMany(ProviderEngagement::class);
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<OrganizationPatientRecord, $this>
     */
    public function patientRecords(): HasMany
    {
        return $this->hasMany(OrganizationPatientRecord::class);
    }

    /**
     * @return HasMany<Encounter, $this>
     */
    public function encounters(): HasMany
    {
        return $this->hasMany(Encounter::class);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * @return HasMany<ConsentGrant, $this>
     */
    public function consentGrantsReceived(): HasMany
    {
        return $this->hasMany(ConsentGrant::class, 'recipient_organization_id');
    }
}
