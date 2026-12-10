<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql (preset_forms): obrazac prvog dolaska ili CRM polja koje je preset postavio biznisu.
 * Definicija nosi razrijesene naslove i polja; nikad odgovore klijenata.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $preset_key
 * @property string $form_key
 * @property array<string, mixed> $definition
 * @property CarbonImmutable $created_at
 */
class PresetForm extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'preset_key', 'form_key', 'definition'];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
