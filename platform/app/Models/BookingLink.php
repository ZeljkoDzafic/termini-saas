<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 06 (booking_links). Kratki link (/r/{code}) i QR kod za online zakazivanje
 * jedne lokacije, opciono jedne usluge, sa UTM oznakama za pracenje izvora.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property string|null $service_id
 * @property string $code
 * @property string $label
 * @property string|null $utm_source
 * @property string|null $utm_medium
 * @property string|null $utm_campaign
 * @property bool $active
 * @property int $click_count
 * @property CarbonImmutable|null $last_clicked_at
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 * @property-read Location|null $location
 * @property-read Service|null $service
 */
class BookingLink extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'location_id', 'service_id', 'code', 'label', 'utm_source', 'utm_medium', 'utm_campaign', 'active', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'click_count' => 'integer',
            'last_clicked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
