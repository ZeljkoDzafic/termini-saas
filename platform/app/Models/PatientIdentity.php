<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 05 — globalni platformski identitet pacijenta (data-model.md "Tri
 * nivoa identiteta"). Klinicki zapis je vlasnistvo ordinacije (organization_patient_records i
 * tenant-owned klinicke tabele), ne ovog identiteta (AGENTS.md "Najvaznija arhitekturna
 * cinjenica"). legal_name_enc/date_of_birth_enc/national_id_hash/contact_enc su bytea —
 * dekriptovanje je posao domenskog sloja, ne modela.
 *
 * @property string $id
 * @property string|null $user_id
 * @property string|null $legal_name_enc
 * @property string|null $date_of_birth_enc
 * @property string|null $national_id_hash
 * @property string|null $contact_enc
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 * @property-read Collection<int, OrganizationPatientRecord> $organizationRecords
 * @property-read Collection<int, Guardianship> $guardianshipsAsWard
 * @property-read Collection<int, Guardianship> $guardianshipsAsGuardian
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, WaitlistEntry> $waitlistEntries
 * @property-read Collection<int, PracticeRelationship> $practiceRelationships
 * @property-read Collection<int, ConsentGrant> $consentGrants
 * @property-read Collection<int, Document> $documents
 * @property-read Collection<int, NotificationLog> $notificationLogs
 * @property-read Collection<int, Invoice> $invoices
 * @property-read Collection<int, Review> $reviews
 */
class PatientIdentity extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'legal_name_enc',
        'date_of_birth_enc',
        'national_id_hash',
        'contact_enc',
    ];

    protected function casts(): array
    {
        return [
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
     * @return HasMany<OrganizationPatientRecord, $this>
     */
    public function organizationRecords(): HasMany
    {
        return $this->hasMany(OrganizationPatientRecord::class);
    }

    /**
     * @return HasMany<Guardianship, $this>
     */
    public function guardianshipsAsWard(): HasMany
    {
        return $this->hasMany(Guardianship::class);
    }

    /**
     * @return HasMany<Guardianship, $this>
     */
    public function guardianshipsAsGuardian(): HasMany
    {
        return $this->hasMany(Guardianship::class, 'guardian_patient_identity_id');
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
     * @return HasMany<PracticeRelationship, $this>
     */
    public function practiceRelationships(): HasMany
    {
        return $this->hasMany(PracticeRelationship::class);
    }

    /**
     * @return HasMany<ConsentGrant, $this>
     */
    public function consentGrants(): HasMany
    {
        return $this->hasMany(ConsentGrant::class);
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return HasMany<NotificationLog, $this>
     */
    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }
}
