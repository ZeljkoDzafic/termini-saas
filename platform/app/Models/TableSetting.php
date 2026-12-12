<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Spec 006: podesavanja rezervacije stolova po lokaciji (interval slotova, buffer, max drustvo, overbooking, depozit).
 *
 * @property string $location_id
 * @property string $organization_id
 * @property int $slot_interval_min
 * @property int $buffer_min
 * @property int $default_dwell_min
 * @property int $max_party_size
 * @property int $min_notice_minutes
 * @property int $max_advance_days
 * @property bool $combine_tables
 * @property int $max_combined_tables
 * @property bool $overbooking_enabled
 * @property int $overbooking_percent
 * @property bool $auto_confirm
 * @property bool $waitlist_enabled
 * @property bool $deposit_enabled
 * @property string|null $deposit_per_person
 * @property int $deposit_min_party
 * @property int $no_show_grace_minutes
 * @property bool $guest_matching_enabled
 */
class TableSetting extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'location_id';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'location_id',
        'organization_id',
        'slot_interval_min',
        'buffer_min',
        'default_dwell_min',
        'max_party_size',
        'min_notice_minutes',
        'max_advance_days',
        'combine_tables',
        'max_combined_tables',
        'overbooking_enabled',
        'overbooking_percent',
        'auto_confirm',
        'waitlist_enabled',
        'deposit_enabled',
        'deposit_per_person',
        'deposit_min_party',
        'no_show_grace_minutes',
        'guest_matching_enabled',
    ];

    protected function casts(): array
    {
        return [
            'slot_interval_min' => 'integer',
            'buffer_min' => 'integer',
            'default_dwell_min' => 'integer',
            'max_party_size' => 'integer',
            'min_notice_minutes' => 'integer',
            'max_advance_days' => 'integer',
            'max_combined_tables' => 'integer',
            'overbooking_percent' => 'integer',
            'deposit_min_party' => 'integer',
            'no_show_grace_minutes' => 'integer',
            'combine_tables' => 'boolean',
            'overbooking_enabled' => 'boolean',
            'auto_confirm' => 'boolean',
            'waitlist_enabled' => 'boolean',
            'deposit_enabled' => 'boolean',
            'guest_matching_enabled' => 'boolean',
            'deposit_per_person' => 'decimal:2',
        ];
    }
}
