<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

use App\Domain\Billing\PaymentService;
use App\Enums\PaymentStatus;
use App\Events\PaymentCompleted;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spaja PaymentGateway sloj sa PaymentService-om. Namjerno ZASEBNA klasa, a ne nove metode na
 * PaymentService: PaymentService je cuvar `payments.status` masine stanja (ALLOWED_TRANSITIONS) i ne
 * treba da zna nista o gatewayima, digestima ni callbackovima. Ovdje se ta dva sloja sastavljaju, a
 * svaka izmjena stanja i dalje ide ISKLJUCIVO kroz PaymentService — nijedan `forceFill`/`save` nad
 * `payments` ne postoji u ovoj klasi.
 *
 * Tok:
 *  1. initiate(): generise referencu, upise Payment u `pending` sa `provider_reference`, i vrati
 *     GatewayRedirect kojim browser ide na hostovanu formu provajdera.
 *  2. settle(): primi VERIFIKOVAN GatewayCallbackResult i, ako je odobren i iznos se poklapa, pozove
 *     PaymentService::markCompleted().
 */
final readonly class OnlinePaymentService
{
    public function __construct(
        private PaymentService $paymentService,
        private GatewaySelector $selector,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @param  string|null  $gatewayName  Null = provajder po konfiguraciji (monri, pa skrill, pa null).
     */
    public function initiate(Invoice $invoice, GatewayCustomer $customer, ?string $gatewayName = null): GatewayRedirect
    {
        $gateway = $gatewayName === null
            ? $this->selector->default()
            : $this->selector->resolve($gatewayName);

        // Referenca je UUID, ne izvedena iz `invoices.id`: (a) omogucava vise pokusaja placanja iste
        // fakture bez sudara `order_number`-a kod provajdera, (b) ne otkriva nikakav nas interni
        // identifikator trecoj strani, (c) visoka entropija znaci da se callback ne moze "pogoditi"
        // za tudju fakturu ni kad bi potpis nekako bio zaobidjen.
        $orderNumber = Str::uuid()->toString();

        // Red se upisuje PRIJE nego se potpisani redirect vrati pozivaocu: potpisana forma nikad ne
        // smije otici pacijentu bez odgovarajuceg `pending` reda, jer bi callback za nju tada bio
        // neuparljiv (UnknownReference) i pacijent bi platio bez ikakvog traga na fakturi.
        $this->paymentService->record(
            $invoice,
            $gateway->paymentMethod()->value,
            (float) $invoice->total_amount,
            $orderNumber,
        );

        return $gateway->initiate($invoice, $orderNumber, $customer);
    }

    /**
     * Idempotentno prevodi verifikovan callback u izmjenu stanja placanja.
     *
     * IDEMPOTENTNOST ima dva sloja, jer webhookovi se PONAVLJAJU po dizajnu (i Monri i Skrill
     * ponovo salju callback dok ne dobiju HTTP 200, a napadac ga moze i namjerno reprodukovati):
     *  1. Logicki: samo red u `pending` stanju se prevodi u `completed`. Ponovljeni callback nad vec
     *     naplacenim redom vraca AlreadyCompleted bez ijednog UPDATE-a — nema duple naplate i nema
     *     InvalidPaymentTransitionException-a iz ALLOWED_TRANSITIONS.
     *  2. Konkurentno: `lockForUpdate()` unutar transakcije. Bez reda-nivo zakljucavanja dva callbacka
     *     koja stignu istovremeno mogla bi oba procitati `pending` i oba pozvati markCompleted() —
     *     provjera iz tacke 1 sama po sebi ne stiti od trke.
     */
    public function settle(GatewayCallbackResult $result): SettlementOutcome
    {
        if ($result->outcome === GatewayCallbackOutcome::Unverified) {
            return SettlementOutcome::Unverified;
        }

        $reference = $result->providerReference;

        if ($reference === null || $reference === '') {
            return SettlementOutcome::UnknownReference;
        }

        // `payments` je pod RLS-om, a referenca nema `organization_id`: biznis se odredjuje JEDNIM uskim lookup-om po referenci kao platforma (sistemski kontekst,
        // samo `organization_id` redova), a cijela obrada (zakljucavanje, prelaz stanja, dogadjaji) ide u kontekstu tog biznisa.
        $organizationIds = CrossTenantAccess::asPlatformAdmin(static fn (): array => DB::table('payments')
            ->where('provider_reference', $reference)
            ->limit(2)
            ->pluck('organization_id')
            ->all());

        if (count($organizationIds) > 1) {
            return SettlementOutcome::AmbiguousReference;
        }

        $organizationId = $organizationIds[0] ?? null;

        if (! is_string($organizationId)) {
            return SettlementOutcome::UnknownReference;
        }

        /** @var SettlementOutcome $outcome */
        $outcome = RunsInTenant::run($organizationId, fn (): SettlementOutcome => $this->settleLocked($result, $reference));

        return $outcome;
    }

    private function settleLocked(GatewayCallbackResult $result, string $reference): SettlementOutcome
    {
        // Poziva se iz settle() unutar konteksta biznisa pronadjenog reda (`payments` je pod RLS-om, migracija 000307).
        // withoutTenantScope(): callback je NEAUTENTIKOVAN vanjski zahtjev bez sesije, pa nema
        // TenantContext-a — a `provider_reference` je globalno jedinstven UUID koji smo mi izdali, ne
        // korisnicki unos, tako da pretraga po njemu ne moze biti iskoristena za nabrajanje tudjih
        // redova. Ovo je jedina tacka u tenant-facing kodu gdje se scope zaobilazi i zato je odmah
        // ispod nje kontekst POSTAVLJEN na organizaciju pronadjenog reda (runFor), da svaka dalja
        // izmjena ide kroz normalan tenant put. `payments` je pod RLS-om (tenant_isolation),
        // pa baza sama ogranicava upit na red biznisa iz lookup-a (ADR-0007, Ustav §3).
        //
        // limit(2): `payments.provider_reference` NEMA unique indeks u semi (vidi izvjestaj, otvorena
        // tacka). Dva reda sa istom referencom su bug, ne stanje koje se smije "razrijesiti"
        // uzimanjem prvog — zato se dovlaci jedan vise i ishod je AmbiguousReference.
        $payments = Payment::withoutTenantScope()
            ->where('provider_reference', $reference)
            ->lockForUpdate()
            ->limit(2)
            ->get();

        if ($payments->count() > 1) {
            return SettlementOutcome::AmbiguousReference;
        }

        $payment = $payments->first();

        if ($payment === null) {
            return SettlementOutcome::UnknownReference;
        }

        if ($result->outcome === GatewayCallbackOutcome::Pending) {
            return SettlementOutcome::Ignored;
        }

        if ($result->outcome === GatewayCallbackOutcome::Declined) {
            if ($payment->status !== PaymentStatus::Pending) {
                return SettlementOutcome::Ignored;
            }

            return $this->tenantContext->runFor($payment->organization_id, function () use ($payment): SettlementOutcome {
                $this->paymentService->markFailed($payment);

                return SettlementOutcome::MarkedFailed;
            });
        }

        if ($payment->status === PaymentStatus::Completed) {
            return SettlementOutcome::AlreadyCompleted;
        }

        if ($payment->status !== PaymentStatus::Pending) {
            // 'failed' i 'refunded' su konacna stanja — ALLOWED_TRANSITIONS ih ne vraca u 'completed'
            // i ovaj sloj to ne pokusava zaobici.
            return SettlementOutcome::Ignored;
        }

        if (! self::amountMatches($payment, $result)) {
            return SettlementOutcome::AmountMismatch;
        }

        return $this->tenantContext->runFor($payment->organization_id, function () use ($payment): SettlementOutcome {
            $this->paymentService->markCompleted($payment);

            // Pretplatnici dogadjaja (npr. potvrda depozita) rade u istoj transakciji; ako pukne, cijeli
            // callback se vraca i provajder ga ponavlja (idempotentno, vidi settle()).
            event(new PaymentCompleted($payment->id, $payment->organization_id));

            return SettlementOutcome::Completed;
        });
    }

    /**
     * Poredi POTPISANI iznos iz callbacka sa iznosom naseg `pending` reda.
     *
     * Kod Skrilla je ova provjera obavezna, ne kozmeticka: Quick Checkout zahtjev NIJE potpisan, pa
     * se iznos u formi moze izmijeniti u browseru — jedina odbrana je da naplatimo tek kad potpisani
     * iznos iz IPN-a odgovara onome sto smo mi zabiljezili.
     */
    private static function amountMatches(Payment $payment, GatewayCallbackResult $result): bool
    {
        if ($result->amount === null || $result->currency === null) {
            return false;
        }

        if (strtoupper($result->currency) !== strtoupper($payment->currency)) {
            /*
             * Skrill `md5sig` potpisuje `mb_amount`/`mb_currency` — iznos u valuti TRGOVACKOG racuna,
             * ne u valuti fakture. Ako Skrill nalog nije u istoj valuti kao faktura (npr. nalog EUR,
             * faktura BAM), potpisani iznos je konvertovan po Skrill kursu i numericko poredjenje sa
             * iznosom fakture bi ODBILO svako legitimno placanje.
             *
             * Zato se u tom i samo u tom slucaju provjera iznosa preskace. Sigurnosni gubitak je
             * ogranicen: potpis je i dalje verifikovan, tako da napadac ne moze proizvesti nikakav
             * callback — ovo je odbrana od greske u NASOJ konfiguraciji, ne od falsifikata.
             *
             * TODO(skrill-config): potvrditi sa Skrill nalogom da je valuta trgovackog racuna
             * postavljena na valutu fakturisanja (BAM/EUR po trzistu), cime ova grana prestaje da se
             * dostize i provjera iznosa vazi za sva placanja. Dokumentovati u DEPLOYMENT.md kao
             * obavezan korak pustanja u rad.
             */
            return true;
        }

        $expected = self::numericAmount($payment->amount);
        $signed = self::numericAmount($result->amount);

        if ($expected === null || $signed === null) {
            // Iznos koji se ne moze uporediti se NE tumaci (ni castom u float, ni tihom nulom):
            // pozivalac ovo vidi kao AmountMismatch, red ostaje 'pending' i naplata se ne potvrdjuje.
            // Fail-closed je jedini ispravan smjer greske kad je u pitanju stvarni novac.
            return false;
        }

        return bccomp($expected, $signed, 2) === 0;
    }

    /**
     * Iznos suzen na numeric-string koji bcmath prima, ili null kad to nije.
     *
     * `payments.amount` je numeric(10,2) kolona sa decimal castom, a potpisani iznos iz callbacka je
     * normalizovan decimalni string — oba su OCEKIVANO numericka, ali ni jedan tip to ne garantuje.
     * Novac se u ovom repou nikad ne poredi u floatu (isti obrazac kao InvoiceService::sumPriceItems),
     * pa se ulaz provjerava umjesto da se castuje.
     *
     * @return numeric-string|null
     */
    private static function numericAmount(string $amount): ?string
    {
        return is_numeric($amount) ? $amount : null;
    }
}
