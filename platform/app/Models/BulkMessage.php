<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (bulk_messages): masovna obavijest segmentu klijenata (samo uz pristanak za marketing).
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $segment_id
 * @property string $body
 * @property string $status
 * @property int $recipients
 * @property int $sent
 * @property int $failed
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $completed_at
 */
class BulkMessage extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'segment_id', 'body', 'status', 'recipients', 'sent', 'failed', 'created_by_user_id', 'completed_at'];

    protected function casts(): array
    {
        return [
            'recipients' => 'integer',
            'sent' => 'integer',
            'failed' => 'integer',
            'created_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
