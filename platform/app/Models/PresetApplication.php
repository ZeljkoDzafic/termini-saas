<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql (preset_applications): dnevnik primjena preseta na biznis.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $preset_key
 * @property list<string> $sections
 * @property list<string> $groups
 * @property array<string, mixed> $summary
 * @property string|null $applied_by_user_id
 * @property CarbonImmutable $applied_at
 */
class PresetApplication extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'preset_key', 'sections', 'groups', 'summary', 'applied_by_user_id', 'applied_at'];

    protected function casts(): array
    {
        return [
            'sections' => 'array',
            'groups' => 'array',
            'summary' => 'array',
            'applied_at' => 'immutable_datetime',
        ];
    }
}
