<?php

declare(strict_types=1);

namespace App\Domain\Billing\Packages;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Billing\Plans\FeatureNotInPlanException;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\ClientPackageStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PlanFeature;
use App\Models\Appointment;
use App\Models\ClientPackage;
use App\Models\Invoice;
use App\Models\PackageRedemption;
use App\Models\Payment;
use App\Models\ServicePackage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Paketi termina (spec 003 T-09 / P4-03): npr. 5 termina za cijenu 4. JEDINO mjesto koje mijenja
 * `client_packages.sessions_remaining`: svaka promjena je red u dnevniku `package_redemptions`
 * (samo dopisivanje) i izmjena stanja u istoj transakciji, pod zakljucavanjem reda.
 *
 * Prodaja paketa NIJE prihod nego obaveza prema klijentu (nema racuna pri prodaji). Svako
 * iskoristenje je placanje `package` na racunu usluge u iznosu `session_value` (cijena / broj
 * termina); prihod se tako priznaje po odradjenom terminu, a racun se zatvara i fiskalizuje kroz
 * CollectPaymentService kao svaki drugi.
 */
final class PackageService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly CollectPaymentService $collect,
        private readonly CurrentUserContext $user,
    ) {}

    /**
     * Prodaje paket klijentu (iz ponude biznisa).
     *
     * @throws FeatureNotInPlanException
     * @throws PackageException
     */
    public function sell(ServicePackage $offer, string $patientIdentityId, ?CarbonImmutable $now = null): ClientPackage
    {
        $this->entitlements->assertFeature($offer->organization_id, PlanFeature::Packages);

        if (! $offer->active) {
            throw PackageException::because(PackageException::OFFER_INACTIVE);
        }

        $now ??= CarbonImmutable::now();
        $sessionValue = bcdiv(CollectPaymentService::numeric($offer->price), (string) $offer->sessions, 2);

        return DB::transaction(function () use ($offer, $patientIdentityId, $now, $sessionValue): ClientPackage {
            $package = ClientPackage::create([
                'organization_id' => $offer->organization_id,
                'service_package_id' => $offer->id,
                'patient_identity_id' => $patientIdentityId,
                'service_id' => $offer->service_id,
                'name' => $offer->name,
                'sessions_total' => $offer->sessions,
                'sessions_remaining' => $offer->sessions,
                'session_value' => $sessionValue,
                'currency' => $offer->currency,
                'status' => ClientPackageStatus::Active,
                'expires_at' => $offer->validity_days !== null ? $now->addDays($offer->validity_days)->utc() : null, // cast pise vrijeme bez pomaka, zona sesije je UTC
                'created_by_user_id' => $this->user->id(),
            ]);

            $this->log($package, 'sale', $offer->sessions, $offer->sessions);

            return $package;
        });
    }

    /**
     * Iskoristenje jednog termina iz paketa na racunu (placanje `package` u iznosu min(vrijednost
     * termina, dug racuna)). Atomarno sa racunom i dnevnikom.
     *
     * @return array{package: ClientPackage, paid_in_full: bool, fiscalized: bool, amount: numeric-string}
     *
     * @throws PackageException
     */
    public function redeem(ClientPackage $package, Invoice $invoice): array
    {
        $this->entitlements->assertFeature($package->organization_id, PlanFeature::Packages);

        /** @var array{0: ClientPackage, 1: numeric-string|null, 2: array{payment: Payment, paid_in_full: bool, fiscalized: bool}|null} $outcome */
        $outcome = DB::transaction(function () use ($package, $invoice): array {
            $locked = ClientPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();
            $target = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ClientPackageStatus::Active) {
                throw PackageException::because($locked->status === ClientPackageStatus::Exhausted ? PackageException::EXHAUSTED : PackageException::NOT_ACTIVE);
            }

            if ($locked->expires_at !== null && $locked->expires_at->isPast()) {
                $this->expire($locked);

                // Istek je trajna promjena (paket vise nije aktivan), pa se ne vraca zajedno sa izuzetkom.
                return [$locked, null, null];
            }

            if ($locked->patient_identity_id !== $target->patient_identity_id) {
                throw PackageException::because(PackageException::WRONG_CLIENT);
            }

            if (! in_array($target->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)
                || bccomp(CollectPaymentService::balance($target), '0', 2) <= 0) {
                throw PackageException::because(PackageException::INVOICE_NOT_PAYABLE);
            }

            if ($locked->currency !== $target->currency) {
                throw PackageException::because(PackageException::CURRENCY_MISMATCH);
            }

            if ($locked->service_id !== null && $target->appointment_id !== null) {
                $serviceId = Appointment::query()->whereKey($target->appointment_id)->value('service_id');

                if ($serviceId !== $locked->service_id) {
                    throw PackageException::because(PackageException::WRONG_SERVICE);
                }
            }

            $value = CollectPaymentService::numeric($locked->session_value);
            $due = CollectPaymentService::balance($target);
            $use = bccomp($value, $due, 2) < 0 ? $value : $due;

            $result = $this->collect->collect($target, 'package', $use);

            // Termin je vec rezervisan iz ovog paketa pri zakazivanju (PackageReservations): racun se samo
            // zatvara (`settle`, 0 termina), bez drugog umanjenja.
            $reserved = $target->appointment_id !== null
                && Appointment::query()->whereKey($target->appointment_id)->value('client_package_id') === $locked->id;

            if ($reserved) {
                $this->log($locked, 'settle', 0, $locked->sessions_remaining, $target->id, $result['payment']->id);
            } else {
                $remaining = $locked->sessions_remaining - 1;

                $locked->forceFill([
                    'sessions_remaining' => $remaining,
                    'status' => $remaining === 0 ? ClientPackageStatus::Exhausted : ClientPackageStatus::Active,
                ])->save();
                $this->log($locked, 'redeem', -1, $remaining, $target->id, $result['payment']->id);
            }

            return [$locked, $use, $result];
        });

        [$locked, $amount, $result] = $outcome;

        if ($amount === null || $result === null) {
            throw PackageException::because(PackageException::EXPIRED);
        }

        return ['package' => $locked, 'paid_in_full' => $result['paid_in_full'], 'fiscalized' => $result['fiscalized'], 'amount' => $amount];
    }

    /**
     * Korekcija osoblja: vraca jedan termin u paket (npr. racun storniran, termin otkazan).
     *
     * @throws PackageException
     */
    public function restore(ClientPackage $package, ?string $note = null): ClientPackage
    {
        return DB::transaction(function () use ($package, $note): ClientPackage {
            $locked = ClientPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ClientPackageStatus::Active, ClientPackageStatus::Exhausted], true)
                || $locked->sessions_remaining >= $locked->sessions_total) {
                throw PackageException::because(PackageException::NOTHING_TO_RESTORE);
            }

            $remaining = $locked->sessions_remaining + 1;
            $locked->forceFill(['sessions_remaining' => $remaining, 'status' => ClientPackageStatus::Active])->save();
            $this->log($locked, 'restore', 1, $remaining, note: self::text($note));

            return $locked;
        });
    }

    /**
     * Otkazivanje paketa: preostali termini se poništavaju (povrat novca je odluka biznisa van sistema).
     *
     * @throws PackageException
     */
    public function cancel(ClientPackage $package, ?string $note = null): ClientPackage
    {
        return DB::transaction(function () use ($package, $note): ClientPackage {
            $locked = ClientPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ClientPackageStatus::Active) {
                throw PackageException::because(PackageException::NOT_ACTIVE);
            }

            $left = $locked->sessions_remaining;
            $locked->forceFill(['sessions_remaining' => 0, 'status' => ClientPackageStatus::Cancelled])->save();

            if ($left > 0) {
                $this->log($locked, 'cancel', -$left, 0, note: self::text($note));
            }

            return $locked;
        });
    }

    /**
     * Scheduler: aktivni paketi kojima je istekao rok (tenant kontekst mora biti postavljen).
     *
     * @return int broj isteklih paketa
     */
    public function expireDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $due = ClientPackage::query()
            ->where('status', ClientPackageStatus::Active->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now->toIso8601String())
            ->get();

        foreach ($due as $package) {
            DB::transaction(function () use ($package): void {
                $locked = ClientPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === ClientPackageStatus::Active) {
                    $this->expire($locked);
                }
            });
        }

        return $due->count();
    }

    private function expire(ClientPackage $package): void
    {
        $left = $package->sessions_remaining;
        $package->forceFill(['sessions_remaining' => 0, 'status' => ClientPackageStatus::Expired])->save();

        if ($left > 0) {
            $this->log($package, 'expire', -$left, 0);
        }
    }

    private function log(ClientPackage $package, string $type, int $sessions, int $balanceAfter, ?string $invoiceId = null, ?string $paymentId = null, ?string $note = null): PackageRedemption
    {
        return PackageRedemption::create([
            'organization_id' => $package->organization_id,
            'client_package_id' => $package->id,
            'type' => $type,
            'sessions' => $sessions,
            'balance_after' => $balanceAfter,
            'invoice_id' => $invoiceId,
            'payment_id' => $paymentId,
            'note' => $note,
            'created_by_user_id' => $this->user->id(),
        ]);
    }

    private static function text(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === null || $value === '' ? null : mb_substr($value, 0, 300);
    }
}
