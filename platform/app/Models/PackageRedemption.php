<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 09 (package_redemptions): dnevnik paketa, SAMO DOPISIVANJE (trigger
 * odbija UPDATE i DELETE). `sessions` je predznacena promjena (+ prodaja/povrat, - iskoristenje).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $client_package_id
 * @property string $type
 * @property int $sessions
 * @property int $balance_after
 * @property string|null $invoice_id
 * @property string|null $payment_id
 * @property string|null $appointment_id
 * @property string|null $note
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 * @property-read ClientPackage|null $clientPackage
 * @property-read Organization|null $organization
 */
class PackageRedemption extends Model
{
    use BelongsToTenant, HasUuids;

    public const array TYPES = ['sale', 'redeem', 'restore', 'expire', 'cancel'];

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'client_package_id', 'type', 'sessions', 'balance_after', 'invoice_id', 'payment_id', 'appointment_id', 'note', 'created_by_user_id'];

    protected function casts(): array
    {
        return [
            'sessions' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ClientPackage, $this>
     */
    public function clientPackage(): BelongsTo
    {
        return $this->belongsTo(ClientPackage::class);
    }
}
