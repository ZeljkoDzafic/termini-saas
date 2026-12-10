<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (client_tags): oznaka klijenata biznisa (npr. VIP, alergija na amonijak).
 *
 * @property string $id
 * @property string|null $preset_key
 * @property string $organization_id
 * @property string $name
 * @property string $color
 * @property CarbonImmutable $created_at
 */
class ClientTag extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'name', 'color', 'preset_key'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    public const array COLORS = ['gray', 'primary', 'success', 'warning', 'danger', 'info'];
}
