<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (crm_settings): jedan red po biznisu (lojalnost, rodjendanska cestitka,
 * prag nedolazaka). Red nastaje lazno kroz Domain\Crm\CrmSettingsRepository.
 *
 * @property string $id
 * @property string $organization_id
 * @property bool $loyalty_enabled
 * @property int $loyalty_points_per_visit
 * @property int $loyalty_redeem_threshold
 * @property bool $birthday_greeting_enabled
 * @property int $birthday_bonus_points
 * @property int|null $no_show_block_threshold
 * @property int $no_show_window_days
 * @property string $default_booking_mode
 * @property CarbonImmutable $updated_at
 */
class CrmSettings extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'crm_settings';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id', 'loyalty_enabled', 'loyalty_points_per_visit', 'loyalty_redeem_threshold',
        'birthday_greeting_enabled', 'birthday_bonus_points', 'no_show_block_threshold', 'no_show_window_days', 'default_booking_mode', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'loyalty_enabled' => 'boolean',
            'loyalty_points_per_visit' => 'integer',
            'loyalty_redeem_threshold' => 'integer',
            'birthday_greeting_enabled' => 'boolean',
            'birthday_bonus_points' => 'integer',
            'no_show_block_threshold' => 'integer',
            'no_show_window_days' => 'integer',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
