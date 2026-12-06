<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 02. Jezik na kojem lokacija stvarno pruza uslugu (vidi
 * data-model.md "Jezici") — ne mijesati sa users.locale (UI jezik).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $location_id
 * @property string $language_code
 * @property bool $staff_available
 * @property-read Location|null $location
 * @property-read Organization|null $organization
 */
class LocationLanguage extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'location_id',
        'language_code',
        'staff_available',
    ];

    protected function casts(): array
    {
        return [
            'staff_available' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
