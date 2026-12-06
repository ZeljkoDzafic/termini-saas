<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Obavjestenje ordinacije pacijentima (kaskada kanala, opt-in kao za podsjetnike).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $body
 * @property string $audience
 * @property CarbonImmutable|null $range_from
 * @property CarbonImmutable|null $range_to
 * @property string|null $created_by_user_id
 * @property int $recipients
 * @property int $sent
 * @property string $status
 * @property CarbonImmutable|null $created_at
 */
class PracticeNotice extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'body', 'audience', 'range_from', 'range_to', 'created_by_user_id', 'recipients', 'sent', 'status'];

    protected function casts(): array
    {
        return [
            'range_from' => 'immutable_date',
            'range_to' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'recipients' => 'integer',
            'sent' => 'integer',
        ];
    }
}
