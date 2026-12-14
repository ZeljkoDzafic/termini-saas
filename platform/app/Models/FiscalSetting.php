<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Fiscal\FiscalOperatingMode;
use App\Support\Fiscal\FiscalTransport;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Postavke fiskalizacije organizacije. `api_key_enc` je sifrovan (cast `encrypted`), skriven iz
 * serijalizacije i nikad se ne prikazuje (UI prikazuje samo "postavljen/nije postavljen").
 *
 * @property string $id
 * @property string $organization_id
 * @property string $jurisdiction
 * @property FiscalOperatingMode $mode
 * @property FiscalTransport $transport
 * @property string|null $base_url
 * @property string|null $api_key_enc Dekriptovan API kljuc (u bazi sifrat)
 * @property string|null $device_serial
 * @property string|null $cashier
 * @property string|null $default_tax_label
 * @property string $receipt_layout
 * @property string $image_format
 * @property bool $training_mode
 * @property array<string, mixed>|null $device_state
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class FiscalSetting extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = [
        'organization_id', 'jurisdiction', 'mode', 'transport', 'base_url', 'api_key_enc', 'device_serial',
        'cashier', 'default_tax_label', 'receipt_layout', 'image_format', 'training_mode', 'device_state',
    ];

    /** @var list<string> */
    protected $hidden = ['api_key_enc'];

    protected function casts(): array
    {
        return [
            'mode' => FiscalOperatingMode::class,
            'transport' => FiscalTransport::class,
            // U bazi je sifrat; pristup atributu vraca otvoreni tekst (samo za FiscalProfile).
            'api_key_enc' => 'encrypted',
            'training_mode' => 'boolean',
            'device_state' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function hasApiKey(): bool
    {
        $raw = $this->getRawOriginal('api_key_enc');

        return is_string($raw) && $raw !== '';
    }
}
