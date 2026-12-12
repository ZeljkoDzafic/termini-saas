<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Spec 006: smjena (rucak, vecera) za dan u sedmici; prva rezervacija od `starts_at`, zadnja od `last_seating_at`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property int $weekday
 * @property string $name
 * @property string $starts_at
 * @property string $last_seating_at
 * @property string $ends_at
 * @property int|null $max_covers
 * @property bool $active
 * @property string|null $preset_key
 */
class TableShift extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'weekday',
        'name',
        'starts_at',
        'last_seating_at',
        'ends_at',
        'max_covers',
        'active',
        'preset_key',
    ];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'max_covers' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** Smjena prelazi ponoc kad se zavrsava prije nego sto pocinje (npr. 18:00-02:00). */
    public function crossesMidnight(): bool
    {
        return substr($this->ends_at, 0, 5) < substr($this->starts_at, 0, 5);
    }

    /**
     * Vremena smjene za lokalni dan (UTC): pocetak, zadnje sjedanje i kraj; za smjenu preko ponoci kraj (i zadnje sjedanje poslije ponoci) pada sljedeci dan.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    public function window(CarbonImmutable $localDay): array
    {
        $start = $localDay->setTimeFromTimeString($this->starts_at);
        $end = $localDay->setTimeFromTimeString($this->ends_at);
        $last = $localDay->setTimeFromTimeString($this->last_seating_at);

        if ($this->crossesMidnight()) {
            $end = $end->addDay();

            if (substr($this->last_seating_at, 0, 5) < substr($this->starts_at, 0, 5)) {
                $last = $last->addDay();
            }
        }

        return [$start->utc(), $last->utc(), $end->utc()];
    }
}
