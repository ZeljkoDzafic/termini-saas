<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql (custom_presets): vlastiti preset biznisa, sacuvan iz trenutne konfiguracije ili
 * uvezen iz JSON-a. `definition` je potpuno razrijesen (doslovni tekstovi, bez kljuceva prevoda).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $preset_key
 * @property string $name
 * @property array<string, mixed> $definition
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 */
class CustomPreset extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'preset_key', 'name', 'definition', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
