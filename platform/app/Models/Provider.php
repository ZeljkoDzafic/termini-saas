<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * db/schema.sql sekcija 02 — globalni platformski identitet stomatologa (data-model.md
 * "Tri nivoa identiteta"). Nije tenant-owned: isti provider moze imati vise
 * provider_engagements u razlicitim organizacijama.
 *
 * @property string $id
 * @property string|null $user_id
 * @property string $display_name
 * @property string|null $professional_title
 * @property int|null $years_experience
 * @property string $profile_status
 * @property bool $accepting_new_patients
 * @property list<string> $specialties
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 * @property-read ProviderProfile|null $profile
 * @property-read Collection<int, ProviderLicense> $licenses
 * @property-read Collection<int, ProviderEducation> $education
 * @property-read Collection<int, ProviderCredential> $credentials
 * @property-read Collection<int, ProviderEngagement> $engagements
 * @property-read Collection<int, ProviderLanguage> $languages
 * @property-read Collection<int, ProviderAbsence> $absences
 * @property-read Collection<int, ProviderBusyInterval> $busyIntervals
 * @property-read Collection<int, Encounter> $encounters
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, EmergencyDutyShift> $emergencyDutyShifts
 */
class Provider extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'display_name',
        'professional_title',
        'years_experience',
        'profile_status',
        'accepting_new_patients',
        'specialties',
    ];

    protected function casts(): array
    {
        return [
            'years_experience' => 'integer',
            'accepting_new_patients' => 'boolean',
            'specialties' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<ProviderProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(ProviderProfile::class);
    }

    /**
     * @return HasMany<ProviderLicense, $this>
     */
    public function licenses(): HasMany
    {
        return $this->hasMany(ProviderLicense::class);
    }

    /**
     * @return HasMany<ProviderEducation, $this>
     */
    public function education(): HasMany
    {
        return $this->hasMany(ProviderEducation::class);
    }

    /**
     * @return HasMany<ProviderCredential, $this>
     */
    public function credentials(): HasMany
    {
        return $this->hasMany(ProviderCredential::class);
    }

    /**
     * @return HasMany<ProviderEngagement, $this>
     */
    public function engagements(): HasMany
    {
        return $this->hasMany(ProviderEngagement::class);
    }

    /**
     * @return HasMany<ProviderLanguage, $this>
     */
    public function languages(): HasMany
    {
        return $this->hasMany(ProviderLanguage::class);
    }

    /**
     * @return HasMany<ProviderAbsence, $this>
     */
    public function absences(): HasMany
    {
        return $this->hasMany(ProviderAbsence::class);
    }

    /**
     * @return HasMany<ProviderBusyInterval, $this>
     */
    public function busyIntervals(): HasMany
    {
        return $this->hasMany(ProviderBusyInterval::class);
    }

    /**
     * @return HasMany<Encounter, $this>
     */
    public function encounters(): HasMany
    {
        return $this->hasMany(Encounter::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<EmergencyDutyShift, $this>
     */
    public function emergencyDutyShifts(): HasMany
    {
        return $this->hasMany(EmergencyDutyShift::class);
    }
}
