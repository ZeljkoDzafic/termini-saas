<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReviewStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 08. Aplikacioni sloj mora provjeriti da appointment_id pripada istom
 * patient_identity_id i da je posjeta zavrsena prije nego dozvoli recenziju (vidi napomena u
 * schema.sql) — DB to ne provjerava CHECK-om, pa ni ovaj model.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string $appointment_id
 * @property int $rating
 * @property string|null $comment
 * @property bool $verified_visit
 * @property ReviewStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable $created_at
 * @property string|null $business_reply
 * @property CarbonImmutable|null $business_reply_at
 * @property CarbonImmutable|null $flagged_at
 * @property string|null $flag_reason
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Appointment|null $appointment
 * @property-read Organization|null $organization
 */
class Review extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'appointment_id',
        'rating',
        'comment',
        'verified_visit',
        'status',
        'published_at',
        'business_reply',
        'business_reply_at',
        'flagged_at',
        'flag_reason',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'verified_visit' => 'boolean',
            'status' => ReviewStatus::class,
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'business_reply_at' => 'immutable_datetime',
            'flagged_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
