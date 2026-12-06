<?php

declare(strict_types=1);

namespace App\Domain\Billing\Installments;

use App\Domain\Billing\CollectPaymentService;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceInstallment;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Purpose;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Plan otplate na rate za jednu fakturu (spec 002, praznina iz analize konkurencije).
 *
 * Rate pokrivaju CIJELI iznos fakture; zadnja rata nosi ostatak od zaokruzivanja, pa je zbir uvijek
 * tacno jednak ukupnom iznosu. Status rate se racuna iz zavrsenih uplata (kaskadno, redom rata):
 * nema statusa u bazi koji bi se mogao razici sa uplatama.
 */
final class InstallmentPlanService
{
    public const MIN_COUNT = 2;

    public const MAX_COUNT = 36;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return list<InvoiceInstallment>
     */
    public function plan(Invoice $invoice, int $count, CarbonImmutable $firstDue, int $intervalMonths = 1): array
    {
        $this->assertOwnInvoice($invoice);

        if (! in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)) {
            throw new InvalidArgumentException('Plan otplate je moguc samo za izdatu, neplacenu fakturu.');
        }

        if ($count < self::MIN_COUNT || $count > self::MAX_COUNT || $intervalMonths < 1 || $intervalMonths > 12) {
            throw new InvalidArgumentException('Neispravan broj rata ili razmak.');
        }

        $totalCents = self::cents((string) $invoice->total_amount);

        if ($totalCents < $count) {
            throw new InvalidArgumentException('Iznos je premali za toliko rata.');
        }

        $base = intdiv($totalCents, $count);

        return DB::transaction(function () use ($invoice, $count, $firstDue, $intervalMonths, $totalCents, $base): array {
            $this->rows($invoice)->delete();
            $rows = [];

            for ($i = 0; $i < $count; $i++) {
                $amount = $i === $count - 1 ? $totalCents - $base * ($count - 1) : $base;
                $rows[] = InvoiceInstallment::create([
                    'organization_id' => $invoice->organization_id,
                    'invoice_id' => $invoice->id,
                    'sequence' => $i + 1,
                    'due_on' => $firstDue->startOfDay()->addMonthsNoOverflow($i * $intervalMonths)->toDateString(),
                    'amount' => number_format($amount / 100, 2, '.', ''),
                ]);
            }

            $this->record($invoice, 'invoice.installments_planned', [
                'count' => $count,
                'first_due' => $firstDue->toDateString(),
                'interval_months' => $intervalMonths,
            ]);

            return $rows;
        });
    }

    public function clear(Invoice $invoice): void
    {
        $this->assertOwnInvoice($invoice);

        DB::transaction(function () use ($invoice): void {
            if ($this->rows($invoice)->delete() > 0) {
                $this->record($invoice, 'invoice.installments_cleared', []);
            }
        });
    }

    /**
     * @return list<array{sequence: int, due_on: CarbonImmutable, amount: string, paid: string, status: 'paid'|'partial'|'due'|'overdue'}>
     */
    public function schedule(Invoice $invoice, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $available = self::cents(CollectPaymentService::paidAmount($invoice));
        $schedule = [];

        foreach ($this->rows($invoice)->orderBy('sequence')->get() as $row) {
            $amount = self::cents((string) $row->amount);
            $covered = min($amount, max(0, $available));
            $available -= $covered;

            $status = match (true) {
                $covered >= $amount => 'paid',
                $row->due_on->lt($today) => 'overdue',
                $covered > 0 => 'partial',
                default => 'due',
            };

            $schedule[] = [
                'sequence' => $row->sequence,
                'due_on' => $row->due_on,
                'amount' => number_format($amount / 100, 2, '.', ''),
                'paid' => number_format($covered / 100, 2, '.', ''),
                'status' => $status,
            ];
        }

        return $schedule;
    }

    /**
     * Eksplicitni organization_id uz RLS i BelongsToTenant (AGENTS.md: tri sloja izolacije).
     *
     * @return Builder<InvoiceInstallment>
     */
    private function rows(Invoice $invoice): Builder
    {
        return InvoiceInstallment::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('invoice_id', $invoice->id);
    }

    private function assertOwnInvoice(Invoice $invoice): void
    {
        $active = app(TenantContext::class)->id();

        if ($active === null || $active !== $invoice->organization_id) {
            throw new InvalidArgumentException('Faktura ne pripada aktivnoj ordinaciji.');
        }
    }

    /**
     * @param  array<string, scalar>  $context
     */
    private function record(Invoice $invoice, string $action, array $context): void
    {
        $actor = Auth::id();

        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'invoices',
            resourceId: $invoice->id,
            patientIdentityId: $invoice->patient_identity_id,
            purpose: Purpose::Billing->value,
            consentGrantId: null,
            result: 'success',
            context: $context,
            actorUserId: is_string($actor) ? $actor : null,
            actingOrganizationId: $invoice->organization_id,
        ));
    }

    private static function cents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
