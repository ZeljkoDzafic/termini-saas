<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FiscalJurisdiction;
use App\Enums\InvoiceStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 09.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $appointment_id
 * @property InvoiceStatus $status
 * @property string $total_amount
 * @property string $currency
 * @property CarbonImmutable|null $issued_at
 * @property CarbonImmutable|null $due_at
 * @property string|null $fiscal_receipt_number
 * @property FiscalJurisdiction|null $fiscal_jurisdiction
 * @property CarbonImmutable|null $fiscalized_at
 * @property array<string, scalar|null>|null $fiscal_payload
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Appointment|null $appointment
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, InvoiceInstallment> $installments
 * @property-read Collection<int, InvoiceLine> $lines
 * @property-read Collection<int, FiscalReceipt> $fiscalReceipts
 * @property-read Collection<int, FiscalOutbox> $fiscalOutbox
 * @property-read Organization|null $organization
 */
class Invoice extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'appointment_id',
        'status',
        'total_amount',
        'currency',
        'issued_at',
        'due_at',
        // Fiskalne kolone (migracija 0001_01_01_000016) NAMJERNO NISU u $fillable: smije ih upisati
        // samo App\Domain\Billing\Fiscalization\FiscalizationRouter, kroz forceFill, nakon uspjesne
        // fiskalizacije. Mass assignment iz zahtjeva (Filament forma, API payload) bi omogucio da se
        // faktura oznaci "fiskalizovanom" bez ijednog poziva poreskom organu.
    ];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'total_amount' => 'decimal:2',
            'issued_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'fiscal_jurisdiction' => FiscalJurisdiction::class,
            'fiscalized_at' => 'immutable_datetime',
            'fiscal_payload' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /**
     * @return HasMany<FiscalReceipt, $this>
     */
    public function fiscalReceipts(): HasMany
    {
        return $this->hasMany(FiscalReceipt::class)->orderBy('created_at');
    }

    /**
     * @return HasMany<FiscalOutbox, $this>
     */
    public function fiscalOutbox(): HasMany
    {
        return $this->hasMany(FiscalOutbox::class)->orderBy('created_at');
    }

    /**
     * @return HasMany<InvoiceInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(InvoiceInstallment::class)->orderBy('sequence');
    }
}
