<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Fiscal\FiscalKind;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fiskalni racun (odgovor uredjaja). `journal` se ne cuva; za stampu/PDF vazi samo `image`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $invoice_id
 * @property string $outbox_id
 * @property string $jurisdiction
 * @property FiscalKind $kind
 * @property string $request_id
 * @property string $fiscal_number
 * @property string|null $counter
 * @property string|null $total_amount
 * @property CarbonImmutable|null $issued_at
 * @property string|null $verification_url
 * @property string|null $qr_code
 * @property string|null $signature
 * @property string|null $signed_by
 * @property string|null $device_serial
 * @property string|null $tin
 * @property int|null $tax_group_revision
 * @property array<int, array<string, mixed>> $tax_items
 * @property string|null $messages
 * @property string|null $image_format
 * @property string|null $image
 * @property bool $print_error
 * @property string|null $referent_number
 * @property CarbonImmutable|null $referent_at
 * @property CarbonImmutable $created_at
 */
class FiscalReceipt extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id', 'invoice_id', 'outbox_id', 'jurisdiction', 'kind', 'request_id', 'fiscal_number',
        'counter', 'total_amount', 'issued_at', 'verification_url', 'qr_code', 'signature', 'signed_by',
        'device_serial', 'tin', 'tax_group_revision', 'tax_items', 'messages', 'image_format', 'image',
        'print_error', 'referent_number', 'referent_at',
    ];

    /** Slika i QR su veliki; ne serijalizuju se slucajno u liste. @var list<string> */
    protected $hidden = ['image', 'qr_code'];

    protected function casts(): array
    {
        return [
            'kind' => FiscalKind::class,
            'total_amount' => 'decimal:2',
            'issued_at' => 'immutable_datetime',
            'tax_group_revision' => 'integer',
            'tax_items' => 'array',
            'print_error' => 'boolean',
            'referent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** Izgled racuna za prikaz/stampu: samo slika iz odgovora uredjaja. */
    public function hasImage(): bool
    {
        return $this->image !== null && $this->image !== '';
    }
}
