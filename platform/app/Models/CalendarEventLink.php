<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (calendar_event_links): termin <-> vanjski kalendarski dogadjaj (idempotentna sinhronizacija).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $connection_id
 * @property string $appointment_id
 * @property string $external_event_id
 * @property CarbonImmutable $synced_at
 */
class CalendarEventLink extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'connection_id', 'appointment_id', 'external_event_id', 'synced_at'];

    protected function casts(): array
    {
        return [
            'synced_at' => 'immutable_datetime',
        ];
    }
}
