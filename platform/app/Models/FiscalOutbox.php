<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Fiscal\FiscalKind;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Red fiskalnih zahtjeva (transactional outbox, ADR-0006/0027). Statusi: pending, sent, failed,
 * needs_reconcile. Ne nosi podatke o klijentu.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $invoice_id
 * @property FiscalKind $kind
 * @property string $idempotency_key
 * @property string $request_id
 * @property string $status
 * @property array<string, mixed> $payload
 * @property int $attempts
 * @property int $post_attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $locked_until
 * @property CarbonImmutable|null $posted_at
 * @property CarbonImmutable|null $last_attempt_at
 * @property string|null $last_error_class
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class FiscalOutbox extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PENDING = 'pending';

    public const string SENT = 'sent';

    public const string FAILED = 'failed';

    public const string NEEDS_RECONCILE = 'needs_reconcile';

    protected $table = 'fiscal_outbox';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = [
        'organization_id', 'invoice_id', 'kind', 'idempotency_key', 'request_id', 'status', 'payload',
        'attempts', 'post_attempts', 'next_attempt_at', 'locked_until', 'posted_at', 'last_attempt_at',
        'last_error_class', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => FiscalKind::class,
            'payload' => 'array',
            'attempts' => 'integer',
            'post_attempts' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'locked_until' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
            'last_attempt_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return HasOne<FiscalReceipt, $this>
     */
    public function receipt(): HasOne
    {
        return $this->hasOne(FiscalReceipt::class, 'outbox_id');
    }

    public function isOpen(): bool
    {
        return $this->status !== self::SENT && $this->status !== self::FAILED;
    }
}
