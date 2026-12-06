<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Informisana saglasnost za zahvat potpisana prstom (spec 002 PX-17). Potpisan red je
 * nepromjenjiv u bazi (trigger); upis potpisa ide iskljucivo kroz TreatmentConsentService.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $provider_id
 * @property string $template_key
 * @property string $title
 * @property string $body
 * @property string $status
 * @property mixed $signer_name_enc
 * @property mixed $signature_enc
 * @property CarbonImmutable|null $signed_at
 * @property string|null $document_hash
 * @property string|null $created_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Provider|null $provider
 */
class TreatmentConsent extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'patient_identity_id', 'provider_id', 'template_key', 'title', 'body', 'status', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'signed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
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
