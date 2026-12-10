<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql (preset_flags): globalni prekidac preseta. Nije tenant tabela; mijenja je iskljucivo
 * platformski admin. Preset bez reda je ukljucen.
 *
 * @property string $preset_key
 * @property bool $enabled
 * @property string|null $updated_by_user_id
 * @property CarbonImmutable $updated_at
 */
class PresetFlag extends Model
{
    protected $primaryKey = 'preset_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['preset_key', 'enabled', 'updated_by_user_id', 'updated_at'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
