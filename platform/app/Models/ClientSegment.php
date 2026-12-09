<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (client_segments): sacuvano pravilo segmentacije klijenata (vidi Domain/Crm/ClientSegmentResolver).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property array<string, mixed> $rules
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 */
class ClientSegment extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'name', 'rules', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
