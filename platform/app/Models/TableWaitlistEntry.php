<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Spec 006: lista cekanja za sto (datum, vremenski prozor, broj gostiju).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property string $patient_identity_id
 * @property int $party_size
 * @property string $desired_date
 * @property string $from_time
 * @property string $to_time
 * @property string $status
 * @property string|null $guest_email_enc
 * @property string $language
 * @property CarbonImmutable|null $notified_at
 * @property CarbonImmutable $created_at
 */
class TableWaitlistEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'patient_identity_id',
        'party_size',
        'desired_date',
        'from_time',
        'to_time',
        'status',
        'guest_email_enc',
        'language',
        'notified_at',
    ];

    protected function casts(): array
    {
        return [
            'party_size' => 'integer',
            'desired_date' => 'date:Y-m-d',
            'notified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
