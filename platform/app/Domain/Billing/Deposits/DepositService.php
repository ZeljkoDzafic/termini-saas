<?php

declare(strict_types=1);

namespace App\Domain\Billing\Deposits;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Exceptions\GatewayNotConfiguredException;
use App\Domain\Billing\Exceptions\UnknownPaymentGatewayException;
use App\Domain\Billing\Gateway\GatewayCustomer;
use App\Domain\Billing\Gateway\GatewaySelector;
use App\Domain\Billing\Gateway\NullPaymentGateway;
use App\Domain\Billing\Gateway\OnlinePaymentService;
use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\PaymentService;
use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Billing\Refunds\RefundFailedException;
use App\Domain\Billing\Refunds\RefundGatewaySelector;
use App\Domain\Onboarding\SignupService;
use App\Domain\Scheduling\GroupSessionService;
use App\Domain\Scheduling\HoldService;
use App\Enums\AppointmentStatus;
use App\Enums\DepositStatus;
use App\Enums\DepositType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanFeature;
use App\Enums\PriceType;
use App\Events\AppointmentConfirmed;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\AppointmentDeposit;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\Payment;
use App\Models\PriceItem;
use App\Models\ProviderEngagement;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Depozit pri online rezervaciji (spec 003 T-10 / P4-02). JEDINO mjesto koje mijenja stanje
 * `appointment_deposits`.
 *
 * Zivotni ciklus (status): pending -> paid -> applied | refund_pending -> refunded | forfeited;
 * pending -> expired.
 *  - hold(): termin se drzi (status `held`, HoldService) i otvara se racun depozita; klijent placa
 *    kroz postojeci gateway sloj (OnlinePaymentService). Rok drzanja je locations.deposit_hold_minutes.
 *  - onPaymentCompleted(): potpisan callback provajdera potvrdjuje termin (`held` -> `confirmed`).
 *  - expireDue(): neplacen depozit oslobadja termin i storno racun depozita.
 *  - cancel/no-show: depozit se vraca ili zadrzava po pravilu otkazivanja lokacije
 *    (patient_cancel_notice_hours); otkazivanje od strane biznisa uvijek vraca depozit.
 *  - applyToInvoice(): kad se izda racun za zavrseni termin, uplata depozita se PREBACUJE na taj
 *    racun (jedna uplata, jedna fiskalizacija), a racun depozita se stornira.
 *
 * FAIL-CLOSED: bez upotrebljivog platnog provajdera (NullPaymentGateway) ili bez funkcije u planu
 * depozit se ne trazi (requirementFor() vraca null) i rezervacija ide kao da depozita nema.
 * Refundacija kroz provajdera radi samo ako ga integracija podrzava (supportsRefund); inace depozit
 * prelazi u `refund_pending` i biznis vraca novac rucno pa potvrdjuje povrat.
 */
final class DepositService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly GatewaySelector $gateways,
        private readonly HoldService $holds,
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
        private readonly OnlinePaymentService $onlinePayments,
    ) {}

    /**
     * Depozit koji se trazi za ovu uslugu na ovoj lokaciji, ili null (bez depozita).
     */
    public function requirementFor(Service $service, Location $location): ?DepositRequirement
    {
        $type = $service->deposit_type ?? DepositType::None;

        if ($type === DepositType::None
            || ! $this->entitlements->hasFeature($service->organization_id, PlanFeature::Deposits)
            || ! $this->gatewayAvailable()) {
            return null;
        }

        $price = $this->fixedPrice($service);
        $value = self::numeric($service->deposit_value ?? '0');

        if ($type === DepositType::Percent) {
            if ($price === null) {
                // Postotak bez jednoznacne (fiksne) cijene se ne nagadja.
                return null;
            }

            $amount = self::roundHalfUp(bcdiv(bcmul($price['amount'], $value, 6), '100', 6));
        } else {
            $amount = $value;

            if ($price !== null && bccomp($amount, $price['amount'], 2) > 0) {
                $amount = $price['amount'];
            }
        }

        if (bccomp($amount, '0', 2) <= 0) {
            return null;
        }

        return new DepositRequirement(
            $amount,
            $price['currency'] ?? $this->defaultCurrency($location),
            min(15, max(5, $location->deposit_hold_minutes ?? 15)),
            max(0, $location->patient_cancel_notice_hours ?? 24),
        );
    }

    /**
     * Depozit zadatog iznosa za lokaciju (rezervacija stola: iznos po osobi x broj gostiju), ili null (bez depozita). Isti fail-closed
     * uslovi kao requirementFor(): funkcija `deposits` u planu i upotrebljiv platni provajder.
     *
     * @param  numeric-string  $amount
     */
    public function requirementForAmount(Location $location, string $amount): ?DepositRequirement
    {
        if (! $this->entitlements->hasFeature($location->organization_id, PlanFeature::Deposits)
            || ! $this->gatewayAvailable()
            || bccomp($amount, '0', 2) <= 0) {
            return null;
        }

        return new DepositRequirement(
            self::roundHalfUp($amount),
            $this->defaultCurrency($location),
            min(15, max(5, $location->deposit_hold_minutes ?? 15)),
            max(0, $location->patient_cancel_notice_hours ?? 24),
        );
    }

    /**
     * Otvara racun depozita za VEC drzan termin (`held`, npr. rezervacija stola sa zauzetim stolom): termin se potvrdjuje uplatom,
     * a istek roka ili odustajanje ga oslobadja (release). Poziva se u tenant transakciji.
     */
    public function holdExisting(Appointment $held, PatientIdentity $patient, DepositRequirement $requirement): AppointmentDeposit
    {
        return DB::transaction(function () use ($held, $patient, $requirement): AppointmentDeposit {
            $organization = Organization::query()->findOrFail($held->organization_id);
            $invoice = $this->invoices->issueAmount($organization, $patient, null, $requirement->amount, $requirement->currency);

            $deposit = AppointmentDeposit::create([
                'organization_id' => $held->organization_id,
                'appointment_id' => $held->id,
                'invoice_id' => $invoice->id,
                'amount' => $requirement->amount,
                'currency' => $requirement->currency,
                'status' => DepositStatus::Pending,
                'expires_at' => self::utcNow()->addMinutes($requirement->holdMinutes),
            ]);
            $deposit->setRelation('appointment', $held);

            return $deposit;
        });
    }

    /**
     * Drzi termin i otvara racun depozita. Poziva ga javno zakazivanje (u tenant transakciji).
     */
    public function hold(
        Service $service,
        Location $location,
        ProviderEngagement $engagement,
        CarbonImmutable $start,
        CarbonImmutable $end,
        PatientIdentity $patient,
        DepositRequirement $requirement,
        string $source = 'public_web',
    ): AppointmentDeposit {
        return DB::transaction(function () use ($service, $location, $engagement, $start, $end, $patient, $requirement, $source): AppointmentDeposit {
            $appointment = $this->holds->hold($service, $location, $engagement, $start, $end, $patient->id, $source);
            $organization = Organization::query()->findOrFail($location->organization_id);
            // Racun depozita NEMA appointment_id: inace bi blokirao "Napravi racun" za termin.
            $invoice = $this->invoices->issueAmount($organization, $patient, null, $requirement->amount, $requirement->currency);

            $deposit = AppointmentDeposit::create([
                'organization_id' => $location->organization_id,
                'appointment_id' => $appointment->id,
                'invoice_id' => $invoice->id,
                'amount' => $requirement->amount,
                'currency' => $requirement->currency,
                'status' => DepositStatus::Pending,
                'expires_at' => self::utcNow()->addMinutes($requirement->holdMinutes),
            ]);
            $deposit->setRelation('appointment', $appointment);

            return $deposit;
        });
    }

    /**
     * Depozit za mjesto polaznika grupnog termina (poziva GroupSessionService u svojoj transakciji): mjesto je vec
     * upisano kao `pending_deposit`, a termin-sesija ostaje potvrdjena. Placanje potvrdjuje mjesto, istek ga oslobadja.
     */
    public function holdAttendee(AppointmentAttendee $attendee, PatientIdentity $patient, DepositRequirement $requirement): AppointmentDeposit
    {
        return DB::transaction(function () use ($attendee, $patient, $requirement): AppointmentDeposit {
            $organization = Organization::query()->findOrFail($attendee->organization_id);
            $invoice = $this->invoices->issueAmount($organization, $patient, null, $requirement->amount, $requirement->currency);

            return AppointmentDeposit::create([
                'organization_id' => $attendee->organization_id,
                'appointment_id' => $attendee->appointment_id,
                'attendee_id' => $attendee->id,
                'invoice_id' => $invoice->id,
                'amount' => $requirement->amount,
                'currency' => $requirement->currency,
                'status' => DepositStatus::Pending,
                'expires_at' => self::utcNow()->addMinutes($requirement->holdMinutes),
            ]);
        });
    }

    /**
     * Priprema uplatu: hostovana forma provajdera za racun depozita.
     *
     * @throws DepositNotPayableException
     */
    public function checkout(AppointmentDeposit $deposit, GatewayCustomer $customer, int $refundNoticeHours = 0): DepositCheckout
    {
        if ($deposit->status !== DepositStatus::Pending) {
            throw DepositNotPayableException::because('nije na cekanju uplate');
        }

        if ($deposit->expires_at->isPast()) {
            throw DepositNotPayableException::because('rok je istekao');
        }

        if (! $this->gatewayAvailable()) {
            throw DepositNotPayableException::because('online placanje nije podeseno');
        }

        $invoice = Invoice::query()->findOrFail($deposit->invoice_id);
        $redirect = $this->onlinePayments->initiate($invoice, $customer);

        return new DepositCheckout($redirect, (string) $deposit->amount, $deposit->currency, $deposit->expires_at, $refundNoticeHours);
    }

    /**
     * Potvrdjena uplata (verifikovan callback provajdera): termin se potvrdjuje. Uplata koja stigne
     * POSLIJE isteka (termin je vec oslobodjen) ide na povrat, nikad na tihu naplatu.
     */
    public function onPaymentCompleted(Payment $payment): ?AppointmentDeposit
    {
        $deposit = $this->lockedByInvoice($payment->invoice_id);

        if (! $deposit instanceof AppointmentDeposit) {
            return null;
        }

        if ($deposit->status === DepositStatus::Pending) {
            $deposit->forceFill(['status' => DepositStatus::Paid, 'payment_id' => $payment->id, 'paid_at' => self::utcNow()])->save();

            if ($deposit->attendee_id !== null) {
                // Grupni termin: uplata potvrdjuje mjesto polaznika (sesija je vec potvrdjena).
                AppointmentAttendee::query()
                    ->whereKey($deposit->attendee_id)
                    ->where('status', AppointmentAttendee::PENDING_DEPOSIT)
                    ->update(['status' => AppointmentAttendee::BOOKED]);

                return $deposit;
            }

            $appointment = Appointment::query()->find($deposit->appointment_id);

            if ($appointment instanceof Appointment && $appointment->status === AppointmentStatus::Held) {
                $appointment->status = AppointmentStatus::Confirmed;
                $appointment->save();

                event(new AppointmentConfirmed((string) $appointment->id, $appointment->organization_id));
            }

            return $deposit;
        }

        if ($deposit->status === DepositStatus::Expired) {
            $deposit->forceFill([
                'status' => DepositStatus::RefundPending,
                'payment_id' => $payment->id,
                'paid_at' => self::utcNow(),
                'resolution' => 'paid_after_expiry',
            ])->save();
        }

        return $deposit;
    }

    /**
     * Oslobadja neplacene depozite kojima je istekao rok (tenant kontekst mora biti postavljen).
     *
     * @return int broj isteklih depozita
     */
    public function expireDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $due = AppointmentDeposit::query()
            ->where('status', DepositStatus::Pending->value)
            ->where('expires_at', '<', $now->toIso8601String())
            ->get();

        foreach ($due as $deposit) {
            $this->release($deposit, 'expired');
        }

        return $due->count();
    }

    /**
     * Oslobadja termin koji ceka depozit (istek roka ili klijent odustao): racun depozita se
     * stornira, otvorena placanja zatvaraju, a termin vraca u slobodne.
     */
    public function release(AppointmentDeposit $deposit, string $resolution): void
    {
        DB::transaction(function () use ($deposit, $resolution): void {
            $locked = $this->locked($deposit);

            if ($locked->status !== DepositStatus::Pending) {
                return;
            }

            $this->abandon($locked, $resolution);

            if ($locked->attendee_id !== null) {
                app(GroupSessionService::class)->dropAttendee($locked->attendee_id, 'deposit_'.$resolution);

                return;
            }

            $appointment = Appointment::query()->find($locked->appointment_id);

            if ($appointment instanceof Appointment) {
                $this->holds->release($appointment);
            }
        });
    }

    /**
     * Termin je otkazan. Neplacen depozit se ukida; placen se vraca ili zadrzava po pravilu lokacije:
     * klijent koji otkaze unutar roka (patient_cancel_notice_hours) gubi depozit, a otkazivanje od
     * strane biznisa (bilo koji razlog osim `patient_request`) uvijek vraca novac.
     */
    public function onAppointmentCancelled(string $appointmentId, string $reason): ?AppointmentDeposit
    {
        // Grupni termin: svaki polaznik ima vlastiti depozit; otkazivanje sesije od strane biznisa vraca sve uplate.
        $attendeeDeposits = AppointmentDeposit::query()
            ->where('appointment_id', $appointmentId)
            ->whereNotNull('attendee_id')
            ->get();

        foreach ($attendeeDeposits as $attendeeDeposit) {
            $this->resolveOnCancel($attendeeDeposit, $reason);
        }

        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointmentId)->whereNull('attendee_id')->first();

        if (! $deposit instanceof AppointmentDeposit) {
            return null;
        }

        return $this->resolveOnCancel($deposit, $reason);
    }

    /**
     * Polaznik je odustao od grupnog termina (GroupSessionService::leave): isto pravilo kao za individualni termin.
     */
    public function onAttendeeCancelled(string $attendeeId, string $reason): ?AppointmentDeposit
    {
        $deposit = AppointmentDeposit::query()->where('attendee_id', $attendeeId)->first();

        return $deposit instanceof AppointmentDeposit ? $this->resolveOnCancel($deposit, $reason) : null;
    }

    /**
     * Polaznik grupnog termina nije dosao: njegov depozit ostaje biznisu.
     */
    public function onAttendeeNoShow(string $attendeeId): ?AppointmentDeposit
    {
        $deposit = AppointmentDeposit::query()->where('attendee_id', $attendeeId)->first();

        if (! $deposit instanceof AppointmentDeposit) {
            return null;
        }

        return DB::transaction(function () use ($deposit): AppointmentDeposit {
            $locked = $this->locked($deposit);

            return $locked->status === DepositStatus::Paid ? $this->forfeit($locked, 'no_show') : $locked;
        });
    }

    private function resolveOnCancel(AppointmentDeposit $deposit, string $reason): AppointmentDeposit
    {
        return DB::transaction(function () use ($deposit, $reason): AppointmentDeposit {
            $locked = $this->locked($deposit);

            if ($locked->status === DepositStatus::Pending) {
                $this->abandon($locked, 'cancelled');

                return $locked;
            }

            if ($locked->status !== DepositStatus::Paid) {
                return $locked;
            }

            return $this->keepsDepositOnCancel($locked, $reason)
                ? $this->forfeit($locked, 'late_cancellation')
                : $this->refund($locked, 'cancelled');
        });
    }

    /**
     * Klijent nije dosao: depozit ostaje biznisu.
     */
    public function onNoShow(string $appointmentId): ?AppointmentDeposit
    {
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointmentId)->whereNull('attendee_id')->first();

        if (! $deposit instanceof AppointmentDeposit) {
            return null;
        }

        return DB::transaction(function () use ($deposit): AppointmentDeposit {
            $locked = $this->locked($deposit);

            return $locked->status === DepositStatus::Paid ? $this->forfeit($locked, 'no_show') : $locked;
        });
    }

    /**
     * Povrat uplacenog depozita: kroz provajdera ako ga integracija podrzava, inace `refund_pending`
     * (biznis vraca novac rucno i potvrdjuje kroz confirmManualRefund()).
     *
     * @throws InvalidDepositTransitionException
     */
    public function refund(AppointmentDeposit $deposit, string $resolution = 'refund'): AppointmentDeposit
    {
        return DB::transaction(function () use ($deposit, $resolution): AppointmentDeposit {
            $locked = $this->locked($deposit);

            if ($locked->status !== DepositStatus::Paid) {
                throw InvalidDepositTransitionException::forAction($locked->status, 'refund');
            }

            $payment = Payment::query()->find($locked->payment_id);

            if ($payment instanceof Payment && $this->gatewayRefund($payment)) {
                return $this->completeRefund($locked, $payment, $resolution);
            }

            $locked->forceFill(['status' => DepositStatus::RefundPending, 'resolution' => $resolution])->save();

            return $locked;
        });
    }

    /**
     * Biznis je rucno vratio novac klijentu.
     *
     * @throws InvalidDepositTransitionException
     */
    public function confirmManualRefund(AppointmentDeposit $deposit): AppointmentDeposit
    {
        return DB::transaction(function () use ($deposit): AppointmentDeposit {
            $locked = $this->locked($deposit);

            if ($locked->status !== DepositStatus::RefundPending) {
                throw InvalidDepositTransitionException::forAction($locked->status, 'confirm_refund');
            }

            $payment = Payment::query()->findOrFail($locked->payment_id);

            return $this->completeRefund($locked, $payment, $locked->resolution ?? 'refund');
        });
    }

    /**
     * Depozit ostaje biznisu (kasno otkazivanje, nedolazak ili odluka osoblja): racun depozita se
     * zatvara i fiskalizuje kao svaka druga naplata (fail-closed ako fiskalizacija nije podesena).
     *
     * @throws InvalidDepositTransitionException
     */
    public function forfeit(AppointmentDeposit $deposit, string $resolution = 'forfeited'): AppointmentDeposit
    {
        $locked = DB::transaction(function () use ($deposit, $resolution): AppointmentDeposit {
            $locked = $this->locked($deposit);

            if ($locked->status !== DepositStatus::Paid) {
                throw InvalidDepositTransitionException::forAction($locked->status, 'forfeit');
            }

            $locked->forceFill(['status' => DepositStatus::Forfeited, 'resolution' => $resolution, 'resolved_at' => self::utcNow()])->save();

            return $locked;
        });

        $this->finalizeInvoice(Invoice::query()->findOrFail($locked->invoice_id));

        return $locked;
    }

    /**
     * Kad se izda racun za termin sa uplacenim depozitom, uplata se prebacuje na taj racun.
     * Vraca null ako nema uplacenog depozita ili depozit ne moze na racun (drugacija valuta ili
     * veci od iznosa racuna) — tada ostaje `paid` i osoblje ga vraca ili zadrzava rucno.
     */
    public function applyToInvoice(Invoice $invoice): ?AppointmentDeposit
    {
        if ($invoice->appointment_id === null) {
            return null;
        }

        $deposit = AppointmentDeposit::query()
            ->where('appointment_id', $invoice->appointment_id)
            ->whereNull('attendee_id')
            ->where('status', DepositStatus::Paid->value)
            ->first();

        if (! $deposit instanceof AppointmentDeposit) {
            return null;
        }

        $applied = DB::transaction(function () use ($deposit, $invoice): ?AppointmentDeposit {
            $locked = $this->locked($deposit);
            $target = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== DepositStatus::Paid
                || $target->currency !== $locked->currency
                || ! in_array($target->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)
                || bccomp(CollectPaymentService::numeric($locked->amount), CollectPaymentService::balance($target), 2) > 0) {
                return null;
            }

            $payment = Payment::query()->findOrFail($locked->payment_id);
            $depositInvoice = Invoice::query()->findOrFail($locked->invoice_id);

            // Uplata prelazi na racun termina; racun depozita ostaje prazan pa se stornira.
            $payment->forceFill(['invoice_id' => $target->id])->save();
            $locked->forceFill([
                'status' => DepositStatus::Applied,
                'applied_invoice_id' => $target->id,
                'resolution' => 'applied',
                'resolved_at' => self::utcNow(),
            ])->save();

            if ($depositInvoice->status === InvoiceStatus::Issued) {
                $this->invoices->void($depositInvoice);
            }

            return $locked;
        });

        if ($applied instanceof AppointmentDeposit && bccomp(CollectPaymentService::balance($invoice->refresh()), '0', 2) <= 0) {
            $this->finalizeInvoice($invoice);
        }

        return $applied;
    }

    /**
     * Da li je racun jos uvijek racun depozita koji ceka ishod (primjena, povrat ili istek) — takav
     * racun se ne nudi za fiskalizaciju.
     */
    public static function isOpenDepositInvoice(Invoice $invoice): bool
    {
        return AppointmentDeposit::query()
            ->where('invoice_id', $invoice->id)
            ->whereIn('status', [DepositStatus::Pending->value, DepositStatus::Paid->value, DepositStatus::RefundPending->value])
            ->exists();
    }

    /**
     * Da li se depozit zasniva na upotrebljivom platnom provajderu (ne NullPaymentGateway).
     */
    public function gatewayAvailable(): bool
    {
        return $this->gateways->default()->identifier() !== NullPaymentGateway::IDENTIFIER;
    }

    private function keepsDepositOnCancel(AppointmentDeposit $deposit, string $reason): bool
    {
        if ($reason !== 'patient_request') {
            return false;
        }

        $appointment = Appointment::query()->find($deposit->appointment_id);
        $location = $appointment instanceof Appointment ? Location::query()->find($appointment->location_id) : null;
        $start = $appointment?->slot->start;

        if (! $location instanceof Location || $start === null) {
            return false;
        }

        return $start->subHours($location->patient_cancel_notice_hours)->isPast();
    }

    private function gatewayRefund(Payment $payment): bool
    {
        // Povrat kroz RefundGateway (iza `payments.refunds.driver`); greska ili odbijanje = `refund_pending`.
        $refundGateway = app(RefundGatewaySelector::class)->for($payment);

        if ($refundGateway !== null) {
            try {
                return $refundGateway->refund($payment, CollectPaymentService::numeric($payment->amount))->accepted;
            } catch (RefundFailedException $e) {
                Log::warning('deposit.refund_failed', ['gateway' => $refundGateway->identifier(), 'payment_id' => $payment->id]);

                return false;
            }
        }

        $identifier = match ($payment->method) {
            PaymentMethod::Card => 'monri',
            PaymentMethod::Wallet => 'skrill',
            default => null,
        };

        if ($identifier === null) {
            return false;
        }

        try {
            $gateway = $this->gateways->resolve($identifier);
        } catch (UnknownPaymentGatewayException|GatewayNotConfiguredException) {
            return false;
        }

        return $gateway->supportsRefund() && $gateway->refund($payment)->accepted;
    }

    private function completeRefund(AppointmentDeposit $deposit, Payment $payment, string $resolution): AppointmentDeposit
    {
        if ($payment->status === PaymentStatus::Completed) {
            $this->payments->refund($payment);
        }

        $deposit->forceFill(['status' => DepositStatus::Refunded, 'resolution' => $resolution, 'resolved_at' => self::utcNow()])->save();
        $invoice = Invoice::query()->findOrFail($deposit->invoice_id);

        if ($invoice->status === InvoiceStatus::Issued) {
            $this->invoices->void($invoice);
        }

        return $deposit;
    }

    /**
     * Neplacen depozit se ukida: racun se stornira, otvorena pokusaja placanja se zatvaraju.
     */
    private function abandon(AppointmentDeposit $deposit, string $resolution): void
    {
        $deposit->forceFill(['status' => DepositStatus::Expired, 'resolution' => $resolution, 'resolved_at' => self::utcNow()])->save();

        $pending = Payment::query()
            ->where('invoice_id', $deposit->invoice_id)
            ->where('status', PaymentStatus::Pending->value)
            ->get();

        foreach ($pending as $payment) {
            $this->payments->markFailed($payment);
        }

        $invoice = Invoice::query()->findOrFail($deposit->invoice_id);

        if ($invoice->status === InvoiceStatus::Issued) {
            $this->invoices->void($invoice);
        }
    }

    private function finalizeInvoice(Invoice $invoice): void
    {
        $invoice->refresh();

        if (! CollectPaymentService::awaitsFiscalization($invoice)) {
            return;
        }

        try {
            app(CollectPaymentService::class)->retryFiscalization($invoice);
        } catch (Throwable $e) {
            // Bez poruke izuzetka (moze sadrzavati podatke racuna; AGENTS.md pravilo 7).
            Log::warning('billing.deposit_invoice_not_closed', ['invoice_id' => $invoice->id, 'exception' => $e::class]);
        }
    }

    private function locked(AppointmentDeposit $deposit): AppointmentDeposit
    {
        return AppointmentDeposit::query()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();
    }

    private function lockedByInvoice(string $invoiceId): ?AppointmentDeposit
    {
        return AppointmentDeposit::query()->where('invoice_id', $invoiceId)->lockForUpdate()->first();
    }

    /**
     * Fiksna cijena usluge iz cjenovnika (samo `fixed` ima jednoznacan iznos), ili null.
     *
     * @return array{amount: numeric-string, currency: string}|null
     */
    private function fixedPrice(Service $service): ?array
    {
        // Bez tenant scope-a jer se poziva i iz javnog (anonimnog) zakazivanja; organization_id je eksplicitan.
        $item = PriceItem::withoutTenantScope()
            ->where('organization_id', $service->organization_id)
            ->where('service_id', $service->id)
            ->where('active', true)
            ->where('price_type', PriceType::Fixed->value)
            ->orderBy('created_at')
            ->first();

        if (! $item instanceof PriceItem || ! is_numeric($item->amount_min)) {
            return null;
        }

        return ['amount' => self::numeric($item->amount_min), 'currency' => $item->currency];
    }

    private function defaultCurrency(Location $location): string
    {
        $country = $location->country_code;

        return $country !== null && isset(SignupService::COUNTRIES[$country]) ? SignupService::COUNTRIES[$country]['currency'] : 'BAM';
    }

    /**
     * Vrijeme za upis u `timestamptz` kolone: Eloquent cast pise "Y-m-d H:i:s" BEZ pomaka, a PostgreSQL
     * ga tumaci u zoni sesije (UTC), pa se upisuje UTC vrijeme (app i sesija su UTC, ADR-0023; prikaz ide kroz zonu lokacije).
     */
    private static function utcNow(): CarbonImmutable
    {
        return CarbonImmutable::now()->utc();
    }

    /**
     * @return numeric-string
     */
    private static function numeric(mixed $value): string
    {
        return number_format(is_numeric($value) ? (float) $value : 0.0, 2, '.', '');
    }

    /**
     * Zaokruzuje na 2 decimale (half up) bez float gresaka.
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    private static function roundHalfUp(string $value): string
    {
        return bcadd(bcadd($value, '0.005', 6), '0', 2);
    }
}
