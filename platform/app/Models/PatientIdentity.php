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
 * @property-read Collection<int, Encounter> $encounters
 * @property-read Collection<int, ClinicalNote> $clinicalNotes
 * @property-read Collection<int, Allergy> $allergies
 * @property-read Collection<int, Medication> $medications
 * @property-read Collection<int, Condition> $conditions
 * @property-read Collection<int, Observation> $observations
 * @property-read Collection<int, ToothEvent> $toothEvents
 * @property-read Collection<int, TreatmentPlan> $treatmentPlans
 * @property-read Collection<int, Procedure> $procedures
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, TriageAssessment> $triageAssessments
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
     * @return HasMany<Encounter, $this>
     */
    public function encounters(): HasMany
    {
        return $this->hasMany(Encounter::class);
    }

    /**
     * @return HasMany<ClinicalNote, $this>
     */
    public function clinicalNotes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class);
    }

    /**
     * @return HasMany<Allergy, $this>
     */
    public function allergies(): HasMany
    {
        return $this->hasMany(Allergy::class);
    }

    /**
     * @return HasMany<Medication, $this>
     */
    public function medications(): HasMany
    {
        return $this->hasMany(Medication::class);
    }

    /**
     * @return HasMany<Condition, $this>
     */
    public function conditions(): HasMany
    {
        return $this->hasMany(Condition::class);
    }

    /**
     * @return HasMany<Observation, $this>
     */
    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    /**
     * @return HasMany<ToothEvent, $this>
     */
    public function toothEvents(): HasMany
    {
        return $this->hasMany(ToothEvent::class);
    }

    /**
     * @return HasMany<TreatmentPlan, $this>
     */
    public function treatmentPlans(): HasMany
    {
        return $this->hasMany(TreatmentPlan::class);
    }

    /**
     * @return HasMany<Procedure, $this>
     */
    public function procedures(): HasMany
    {
        return $this->hasMany(Procedure::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<TriageAssessment, $this>
     */
    public function triageAssessments(): HasMany
    {
        return $this->hasMany(TriageAssessment::class);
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
