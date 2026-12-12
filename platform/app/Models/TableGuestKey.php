<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Spec 006 O02: slijepi indeks (HMAC normalizovanog telefona ili e-maila po biznisu) koji vezuje gosta za identitet; nastaje samo uz pristanak gosta
 * (ili unos osoblja) i samo kad je ukljucen `table_settings.guest_matching_enabled`. Ne sadrzi citljiv kontakt.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string $kind
 * @property string $key_hash
 * @property string $consent_source
 */
class TableGuestKey extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'patient_identity_id', 'kind', 'key_hash', 'consent_source', 'consented_at'];
}
