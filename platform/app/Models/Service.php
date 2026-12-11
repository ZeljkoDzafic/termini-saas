<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BookingMode;
use App\Enums\DepositType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 06.
 *
 * @property string $id
 * @property string|null $preset_key
 * @property string $organization_id
 * @property string $name
 * @property string $category
 * @property int $duration_min
 * @property int $buffer_before_min
 * @property string|null $aftercare_instructions
 * @property int $buffer_after_min
 * @property BookingMode $booking_mode
 * @property list<string> $required_capabilities
 * @property bool $public
 * @property bool $emergency
 * @property int $emergency_reserve_slots_per_day
 * @property int|null $max_bookings_per_day
 * @property int|null $min_notice_minutes
 * @property int|null $max_advance_days
 * @property string|null $online_meeting_provider
 * @property string|null $online_meeting_url
 * @property DepositType $deposit_type
 * @property string $deposit_value
 * @property string|null $color
 * @property int $resource_quantity
 * @property int|null $group_capacity
 * @property-read Collection<int, Appointment> $appointments
 * @property-read Collection<int, PriceItem> $priceItems
 * @property-read Collection<int, ServiceVariant> $variants
 * @property-read Collection<int, ServicePhase> $phases
 * @property-read Collection<int, WaitlistEntry> $waitlistEntries
 * @property-read Organization|null $organization
 */
class Service extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'name',
        'category',
        'duration_min',
        'buffer_before_min',
        'buffer_after_min',
        'booking_mode',
        'required_capabilities',
        'public',
        'emergency',
        'emergency_reserve_slots_per_day',
        'aftercare_instructions',
        'color',
        'resource_quantity',
        'group_capacity',
        'max_bookings_per_day',
        'min_notice_minutes',
        'max_advance_days',
        'online_meeting_provider',
        'online_meeting_url',
        'deposit_type',
        'deposit_value',
        'preset_key',
    ];

    protected function casts(): array
    {
        return [
            'duration_min' => 'integer',
            'buffer_before_min' => 'integer',
            'buffer_after_min' => 'integer',
            'booking_mode' => BookingMode::class,
            'required_capabilities' => 'array',
            'public' => 'boolean',
            'emergency' => 'boolean',
            'emergency_reserve_slots_per_day' => 'integer',
            'max_bookings_per_day' => 'integer',
            'resource_quantity' => 'integer',
            'group_capacity' => 'integer',
            'min_notice_minutes' => 'integer',
            'max_advance_days' => 'integer',
            'deposit_type' => DepositType::class,
            'deposit_value' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<ServicePhase, $this>
     */
    public function phases(): HasMany
    {
        return $this->hasMany(ServicePhase::class)->orderBy('position');
    }

    /**
     * @return HasMany<ServiceVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ServiceVariant::class)->orderBy('position')->orderBy('name');
    }

    /**
     * @return HasMany<PriceItem, $this>
     */
    public function priceItems(): HasMany
    {
        return $this->hasMany(PriceItem::class);
    }

    /**
     * @return HasMany<WaitlistEntry, $this>
     */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }
}
