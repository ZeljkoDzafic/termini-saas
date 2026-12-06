<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Radni nalog zubotehnickoj laboratoriji (spec 002 PX-18).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $provider_id
 * @property string $lab_name
 * @property string|null $lab_contact
 * @property string $work_type
 * @property string|null $teeth
 * @property string|null $shade
 * @property string|null $instructions
 * @property CarbonImmutable|null $due_date
 * @property string $status
 * @property string|null $lab_price
 * @property string $currency
 * @property string|null $lab_note
 * @property string|null $created_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Provider|null $provider
 */
class LabOrder extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public const array WORK_TYPES = ['crown', 'bridge', 'veneer', 'inlay', 'implant_crown', 'denture', 'partial_denture', 'night_guard', 'aligner', 'other'];

    public const array STATUSES = ['sent', 'accepted', 'in_progress', 'ready', 'delivered', 'cancelled'];

    /** @var list<string> */
    protected $fillable = ['organization_id', 'patient_identity_id', 'provider_id', 'lab_name', 'lab_contact', 'work_type', 'teeth', 'shade', 'instructions', 'due_date', 'status', 'lab_price', 'currency', 'lab_note', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'due_date' => 'immutable_date',
            'lab_price' => 'decimal:2',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** Kratka sifra naloga za laboratoriju (bez imena pacijenta). */
    public function code(): string
    {
        return 'LAB-'.mb_strtoupper(substr(str_replace('-', '', $this->id), -6));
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
}
