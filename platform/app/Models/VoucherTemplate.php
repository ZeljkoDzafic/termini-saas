<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql (voucher_templates): predlozak poklon bona (iznos, valuta, rok vazenja). Sam bon
 * nastaje izdavanjem kroz VoucherService::issue.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $preset_key
 * @property string $name
 * @property string $amount
 * @property string $currency
 * @property int|null $validity_days
 * @property bool $active
 * @property CarbonImmutable $created_at
 */
class VoucherTemplate extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'preset_key', 'name', 'amount', 'currency', 'validity_days', 'active'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'validity_days' => 'integer',
            'active' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
