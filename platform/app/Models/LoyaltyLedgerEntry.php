<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (loyalty_ledger): dnevnik bodova lojalnosti, samo dopisivanje (trigger).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $appointment_id
 * @property int $points
 * @property string $reason
 * @property string|null $note
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 */
class LoyaltyLedgerEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'patient_identity_id', 'appointment_id', 'points', 'reason', 'note', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected $table = 'loyalty_ledger';

    public const array REASONS = ['visit', 'birthday', 'manual', 'redeem'];
}
