<?php

declare(strict_types=1);

namespace App\Domain\Billing\Vouchers;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Billing\Plans\FeatureNotInPlanException;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\InvoiceStatus;
use App\Enums\PlanFeature;
use App\Enums\VoucherStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Poklon bonovi (spec 003 T-09 / P4-03): kod, saldo, istek, iskoristenje pri placanju racuna.
 * JEDINO mjesto koje mijenja `vouchers.balance`: svaka promjena je red u dnevniku
 * `voucher_transactions` (samo dopisivanje) i izmjena salda u istoj transakciji, pod
 * zakljucavanjem reda — dva istovremena iskoristenja istog bona ne mogu potrositi isti novac.
 *
 * Prodaja bona NIJE prihod nego obaveza prema klijentu: nema racuna ni fiskalizacije pri
 * izdavanju. Prihod nastaje pri iskoristenju, kao placanje (`payments.method = voucher`) na racunu
 * usluge, koje ide kroz CollectPaymentService (fiskalizacija racuna kad je u cijelosti placen).
 * Iznosi su bcmath stringovi (decimal:2), bez float gresaka.
 */
final class VoucherService
{
    /** Bez 0/O/1/I/L radi citljivosti pri prepisivanju sa kartice. */
    private const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly CollectPaymentService $collect,
        private readonly CurrentUserContext $user,
    ) {}

    /**
     * Izdaje bon sa novim jedinstvenim kodom.
     *
     * @param  numeric-string  $amount
     *
     * @throws FeatureNotInPlanException
     * @throws VoucherException
     */
    public function issue(
        string $organizationId,
        string $amount,
        string $currency = 'BAM',
        ?CarbonImmutable $expiresAt = null,
        ?string $recipientName = null,
        ?string $buyerPatientIdentityId = null,
        ?string $note = null,
    ): Voucher {
        $this->entitlements->assertFeature($organizationId, PlanFeature::Vouchers);

        if (bccomp($amount, '0', 2) <= 0) {
            throw VoucherException::because(VoucherException::INVALID_AMOUNT);
        }

        return DB::transaction(function () use ($organizationId, $amount, $currency, $expiresAt, $recipientName, $buyerPatientIdentityId, $note): Voucher {
            $voucher = $this->createWithUniqueCode($organizationId, [
                'initial_amount' => $amount,
                'balance' => $amount,
                'currency' => strtoupper($currency),
                'status' => VoucherStatus::Active,
                'expires_at' => $expiresAt?->utc(), // zona sesije baze je UTC; cast pise vrijeme bez pomaka
                'recipient_name' => self::text($recipientName, 120),
                'buyer_patient_identity_id' => $buyerPatientIdentityId,
                'note' => self::text($note, 300),
                'created_by_user_id' => $this->user->id(),
            ]);

            $this->log($voucher, 'issue', $amount, $amount);

            return $voucher;
        });
    }

    /**
     * Trazi bon po kodu u tenant kontekstu; razmaci, crtice i velika/mala slova se ignorisu.
     */
    public function findByCode(string $code): ?Voucher
    {
        $normalized = self::normalize($code);

        return Voucher::query()->where('code', $normalized)->first();
    }

    /**
     * Iskoristenje bona na racunu: placanje `voucher` u iznosu `$amount` (podrazumijevano koliko
     * stane: min(saldo bona, dug racuna)). Atomarno: bon, dnevnik i uplata na racun su jedna
     * transakcija; greska bilo gdje vraca sve.
     *
     * @param  numeric-string|null  $amount
     * @return array{voucher: Voucher, paid_in_full: bool, fiscalized: bool, amount: numeric-string}
     *
     * @throws VoucherException
     */
    public function redeem(Voucher $voucher, Invoice $invoice, ?string $amount = null): array
    {
        $this->entitlements->assertFeature($voucher->organization_id, PlanFeature::Vouchers);

        /** @var array{0: Voucher, 1: numeric-string|null, 2: array{payment: Payment, paid_in_full: bool, fiscalized: bool}|null} $outcome */
        $outcome = DB::transaction(function () use ($voucher, $invoice, $amount): array {
            $locked = Voucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            $target = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== VoucherStatus::Active) {
                throw VoucherException::because(VoucherException::NOT_ACTIVE);
            }

            if ($locked->expires_at !== null && $locked->expires_at->isPast()) {
                $this->expire($locked);

                // Istek je trajna promjena (bon vise nije aktivan), pa se ne vraca zajedno sa izuzetkom.
                return [$locked, null, null];
            }

            if (! in_array($target->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)) {
                throw VoucherException::because(VoucherException::INVOICE_NOT_PAYABLE);
            }

            if ($locked->currency !== $target->currency) {
                throw VoucherException::because(VoucherException::CURRENCY_MISMATCH);
            }

            $due = CollectPaymentService::balance($target);
            $balance = CollectPaymentService::numeric($locked->balance);
            $use = $amount === null ? (bccomp($balance, $due, 2) < 0 ? $balance : $due) : CollectPaymentService::numeric($amount);

            if (bccomp($use, '0', 2) <= 0) {
                throw VoucherException::because(VoucherException::INVALID_AMOUNT);
            }

            if (bccomp($use, $balance, 2) > 0 || bccomp($use, $due, 2) > 0) {
                throw VoucherException::because(VoucherException::AMOUNT_TOO_HIGH);
            }

            $result = $this->collect->collect($target, 'voucher', $use);
            $remaining = bcsub($balance, $use, 2);

            $locked->forceFill([
                'balance' => $remaining,
                'status' => bccomp($remaining, '0', 2) === 0 ? VoucherStatus::Redeemed : VoucherStatus::Active,
            ])->save();
            $this->log($locked, 'redeem', '-'.$use, $remaining, $target->id, $result['payment']->id);

            return [$locked, $use, $result];
        });

        [$locked, $applied, $result] = $outcome;

        if ($applied === null || $result === null) {
            throw VoucherException::because(VoucherException::EXPIRED);
        }

        return ['voucher' => $locked, 'paid_in_full' => $result['paid_in_full'], 'fiscalized' => $result['fiscalized'], 'amount' => $applied];
    }

    /**
     * Otkazivanje bona (greska pri izdavanju, povrat novca kupcu): preostali saldo se poništava.
     *
     * @throws VoucherException
     */
    public function cancel(Voucher $voucher, ?string $note = null): Voucher
    {
        return DB::transaction(function () use ($voucher, $note): Voucher {
            $locked = Voucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== VoucherStatus::Active) {
                throw VoucherException::because(VoucherException::NOT_ACTIVE);
            }

            $balance = CollectPaymentService::numeric($locked->balance);
            $locked->forceFill(['balance' => '0.00', 'status' => VoucherStatus::Cancelled])->save();
            $this->log($locked, 'cancel', '-'.$balance, '0.00', note: self::text($note, 300));

            return $locked;
        });
    }

    /**
     * Scheduler: aktivni bonovi kojima je istekao rok (tenant kontekst mora biti postavljen).
     *
     * @return int broj isteklih bonova
     */
    public function expireDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $due = Voucher::query()
            ->where('status', VoucherStatus::Active->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now->toIso8601String())
            ->get();

        foreach ($due as $voucher) {
            DB::transaction(function () use ($voucher): void {
                $locked = Voucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === VoucherStatus::Active) {
                    $this->expire($locked);
                }
            });
        }

        return $due->count();
    }

    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /**
     * Kod za prikaz: XXXX-XXXX-XXXX.
     */
    public static function format(string $code): string
    {
        return implode('-', str_split($code, 4));
    }

    private function expire(Voucher $voucher): void
    {
        $balance = CollectPaymentService::numeric($voucher->balance);
        $voucher->forceFill(['balance' => '0.00', 'status' => VoucherStatus::Expired])->save();

        if (bccomp($balance, '0', 2) > 0) {
            $this->log($voucher, 'expire', '-'.$balance, '0.00');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createWithUniqueCode(string $organizationId, array $attributes): Voucher
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                // Savepoint: neuspjeh unique indeksa ne smije pokvariti vanjsku transakciju.
                return DB::transaction(fn (): Voucher => Voucher::create([...$attributes, 'organization_id' => $organizationId, 'code' => self::generateCode()]));
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw VoucherException::because('code_generation_failed');
    }

    private static function generateCode(): string
    {
        $code = '';

        for ($i = 0; $i < 12; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    private function log(Voucher $voucher, string $type, string $amount, string $balanceAfter, ?string $invoiceId = null, ?string $paymentId = null, ?string $note = null): VoucherTransaction
    {
        return VoucherTransaction::create([
            'organization_id' => $voucher->organization_id,
            'voucher_id' => $voucher->id,
            'type' => $type,
            'amount' => $amount,
            'balance_after' => $balanceAfter,
            'invoice_id' => $invoiceId,
            'payment_id' => $paymentId,
            'note' => $note,
            'created_by_user_id' => $this->user->id(),
        ]);
    }

    private static function text(?string $value, int $max): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === null || $value === '' ? null : mb_substr($value, 0, $max);
    }
}
