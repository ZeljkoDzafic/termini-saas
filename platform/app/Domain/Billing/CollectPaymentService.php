<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Billing\Exceptions\InvalidInvoiceTransitionException;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Naplata na pultu (spec 002 PX-04/05): djelimicne uplate, zatvaranje racuna i fiskalizacija.
 *
 * Racun prelazi u `paid` (i tek tada se fiskalizuje, InvoiceService::markPaid) kad zbir
 * ZAVRSENIH uplata pokrije ukupan iznos. Do tada ostaje `issued` sa vidljivim preostalim dugom.
 *
 * Fiskalizacija je fail-closed (FiscalizationRouter): ako jurisdikcija nije podesena, markPaid baca
 * izuzetak i racun ostaje `issued`. Uplata je tada ipak evidentirana (novac je primljen), a
 * pozivalac dobija `fiscalized: false` da korisniku jasno kaze sta se desilo. U log ide samo klasa
 * izuzetka, nikad poruka (moze sadrzati podatke racuna; AGENTS.md pravilo 7).
 */
final class CollectPaymentService
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * @return numeric-string
     */
    public static function paidAmount(Invoice $invoice): string
    {
        $sum = Payment::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Completed->value)
            ->sum('amount');

        return self::numeric($sum);
    }

    /**
     * @return numeric-string
     */
    public static function balance(Invoice $invoice): string
    {
        return bcsub(self::numeric($invoice->total_amount), self::paidAmount($invoice), 2);
    }

    /**
     * @return numeric-string
     */
    public static function numeric(mixed $value): string
    {
        return number_format(is_numeric($value) ? (float) $value : 0.0, 2, '.', '');
    }

    /**
     * @return array{payment: Payment, paid_in_full: bool, fiscalized: bool}
     */
    public function collect(Invoice $invoice, string $method, string $amount): array
    {
        $amount = self::numeric($amount);

        if (bccomp($amount, '0', 2) <= 0) {
            throw new InvalidArgumentException('Iznos uplate mora biti veci od nule.');
        }

        // Provjera stanja i upis uplate su JEDNA transakcija nad zakljucanim racunom: dvije
        // istovremene naplate istog racuna se serijalizuju, pa druga vidi vec umanjen dug i ne
        // moze preplatiti racun (nalaz Codex review-a na PR #8). Storno koristi isti lock.
        [$payment, $paidInFull] = DB::transaction(function () use ($invoice, $method, $amount): array {
            $locked = $this->lock($invoice);

            if (! in_array($locked->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)) {
                throw InvalidInvoiceTransitionException::forStatuses($locked->status, InvoiceStatus::Paid);
            }

            $balance = self::balance($locked);

            if (bccomp($amount, $balance, 2) > 0) {
                throw new PaymentExceedsBalanceException($balance);
            }

            $payment = $this->payments->markCompleted($this->payments->record($locked, $method, (float) $amount));

            return [$payment, bccomp(self::balance($locked), '0', 2) <= 0];
        });

        if (! $paidInFull) {
            return ['payment' => $payment, 'paid_in_full' => false, 'fiscalized' => false];
        }

        return ['payment' => $payment, 'paid_in_full' => true, 'fiscalized' => $this->finalize($invoice)];
    }

    /**
     * Racun je u cijelosti placen, ali fiskalizacija nije uspjela (npr. jurisdikcija tada nije bila
     * podesena). Ponovni pokusaj zatvara racun BEZ nove uplate (nalaz Codex review-a na PR #8).
     */
    public static function awaitsFiscalization(Invoice $invoice): bool
    {
        return in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)
            && bccomp(self::numeric($invoice->total_amount), '0', 2) > 0
            && bccomp(self::balance($invoice), '0', 2) <= 0
            // Racun depozita ceka ishod (primjena na racun termina, povrat ili istek), ne fiskalizaciju.
            && ! DepositService::isOpenDepositInvoice($invoice);
    }

    public function retryFiscalization(Invoice $invoice): bool
    {
        $ready = DB::transaction(fn (): bool => self::awaitsFiscalization($this->lock($invoice)));

        if (! $ready) {
            throw InvalidInvoiceTransitionException::forStatuses($invoice->status, InvoiceStatus::Paid);
        }

        return $this->finalize($invoice);
    }

    private function finalize(Invoice $invoice): bool
    {
        try {
            $this->invoices->markPaid($invoice->refresh());
        } catch (Throwable $e) {
            Log::warning('billing.fiscalization_failed', ['invoice_id' => $invoice->id, 'exception' => $e::class]);
            $invoice->refresh();

            return false;
        }

        // Outbox tok (OFS): markPaid ne baca izuzetak kad racun "ceka fiskalizaciju" (mode=required),
        // pa se uspjeh utvrdjuje iz stvarnog statusa, ne iz izostanka izuzetka.
        return $invoice->refresh()->status === InvoiceStatus::Paid;
    }

    private function lock(Invoice $invoice): Invoice
    {
        return Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Storno je dozvoljen samo racunu bez ijedne zavrsene uplate: primljen novac se vraca kroz
     * PaymentService::refund(), ne brisanjem racuna iz evidencije.
     */
    public function void(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice): Invoice {
            if (bccomp(self::paidAmount($this->lock($invoice)), '0', 2) > 0) {
                throw new InvoiceHasPaymentsException;
            }

            return $this->invoices->void($invoice->refresh());
        });
    }
}
