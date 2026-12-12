<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DepositStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 09 (appointment_deposits). Stanje mijenja ISKLJUCIVO DepositService.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $appointment_id
 * @property string|null $attendee_id
 * @property string $invoice_id
 * @property string|null $payment_id
 * @property string|null $applied_invoice_id
 * @property string $amount
 * @property string $currency
 * @property DepositStatus $status
 * @property string|null $resolution
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable $created_at
 * @property-read Appointment|null $appointment
 * @property-read Invoice|null $invoice
 * @property-read Payment|null $payment
 * @property-read Organization|null $organization
 */
class AppointmentDeposit extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'appointment_id',
        'attendee_id',
        'invoice_id',
        'payment_id',
        'applied_invoice_id',
        'amount',
        'currency',
        'status',
        'resolution',
        'expires_at',
        'paid_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => DepositStatus::class,
            'expires_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * Depozit koji jos drzi sopstveni racun (do primjene na racun termina, povrata ili isteka).
     */
    public function isOpen(): bool
    {
        return in_array($this->status, [DepositStatus::Pending, DepositStatus::Paid, DepositStatus::RefundPending], true);
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
