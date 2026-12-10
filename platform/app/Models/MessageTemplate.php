<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (message_templates): tekst koji osoblje ubacuje u odgovor ili masovnu obavijest.
 *
 * @property string $id
 * @property string|null $preset_key
 * @property string $organization_id
 * @property string $name
 * @property string $body
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 */
class MessageTemplate extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'name', 'body', 'created_by_user_id', 'preset_key'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }
}
