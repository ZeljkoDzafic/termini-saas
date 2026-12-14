<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Stabilan numericki kod stavke kataloga za fiskalni racun (OFS GTIN, 8-14 znakova).
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $price_item_id
 * @property int $code_number
 * @property string|null $fiscal_name
 * @property string|null $tax_label
 * @property CarbonImmutable $created_at
 */
class FiscalItemCode extends Model
{
    use BelongsToTenant, HasUuids;

    public const int MIN_LENGTH = 8;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'price_item_id', 'fiscal_name', 'tax_label'];

    protected function casts(): array
    {
        return [
            'code_number' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** Kod za racun: code_number dopunjen vodecim nulama na najmanje 8 znakova (preporuka OFS-a). */
    public function code(): string
    {
        return str_pad((string) $this->code_number, self::MIN_LENGTH, '0', STR_PAD_LEFT);
    }
}
