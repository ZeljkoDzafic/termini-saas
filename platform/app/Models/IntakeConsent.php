<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql (intake_consents): saglasnost uz samoprijavu, vezana za verziju i hash prikazanog teksta.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_intake_id
 * @property string|null $patient_identity_id
 * @property string $scope
 * @property string $consent_version
 * @property string $text_sha256
 * @property string $locale
 * @property CarbonImmutable $granted_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $revoked_reason
 * @property string|null $revoked_by_user_id
 */
class IntakeConsent extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'patient_intake_id', 'patient_identity_id', 'scope', 'consent_version', 'text_sha256', 'locale', 'granted_at', 'revoked_at', 'revoked_reason', 'revoked_by_user_id'];

    protected function casts(): array
    {
        return [
            'granted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }
}
