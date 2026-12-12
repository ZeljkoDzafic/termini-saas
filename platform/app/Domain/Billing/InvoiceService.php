<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Billing\Exceptions\IndeterminatePriceItemException;
use App\Domain\Billing\Exceptions\InvalidInvoiceTransitionException;
use App\Enums\InvoiceStatus;
use App\Enums\PriceType;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PriceItem;
use App\Models\ServiceVariant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * T1206: `db/schema.sql` sekcija 09 nema zasebnu invoice_line_items tabelu — `invoices` nosi samo
 * `total_amount`, bez stavki. issue() zato prima SAMO listu ID-jeva stavki cjenovnika radi
 * izracuna `total_amount` (prost zbir), ne kreira nikakav perzistentan red "stavke fakture":
 * itemizacija (koja stavka je koliko doprinijela iznosu) namjerno NIJE u dosegu trenutne seme.
 * Ovo je eksplicitna, dokumentovana granica dosega (AGENTS.md "ne popunjavaj rupu pretpostavkom"),
 * ne prećutno zaboravljena funkcionalnost.
 *
 * Samo `fixed` price_type ima jednoznacan iznos (amount_min, uz amount_max=NULL po CHECK-u iz
 * PriceItemService). `range` i `estimate_after_exam` namjerno NEMAJU jedan tacan broj (cijena se
 * odredjuje nakon pregleda/dogovora) — bez tabele stavki koja bi nosila POTVRDJEN iznos po
 * stavci, issue() odbija takve stavke (IndeterminatePriceItemException) umjesto da nagadja
 * (npr. tiho uzme amount_min kao "procjenu", sto bi bilo pogresno predstavljanje stvarno
 * naplacenog iznosa na fakturi).
 */
final class InvoiceService
{
    /**
     * @var array<string, list<string>>
     */
    private const array ALLOWED_TRANSITIONS = [
        'draft' => ['issued', 'void'],
        'issued' => ['paid', 'void', 'overdue'],
        'paid' => [],
        'void' => [],
        'overdue' => [],
    ];

    public function __construct(
        private readonly FiscalizationAdapter $fiscalizationAdapter,
    ) {}

    /**
     * @param  list<string>  $lineItemPriceItemIds
     */
    public function issue(
        Organization $organization,
        PatientIdentity $patient,
        ?Appointment $appointment,
        array $lineItemPriceItemIds,
    ): Invoice {
        // Termin sa izabranom varijantom koja ima cijenu: iznos varijante se dodaje na stavke cjenovnika. Stavka cjenovnika
        // vezana za USLUGU nosi osnovnu cijenu, pa je forma za racun ne predlaze kad varijanta ima svoju cijenu (inace bi
        // se cijena brojala dva puta).
        $totalAmount = bcadd($this->sumPriceItems($organization, $lineItemPriceItemIds), $this->variantAmount($organization, $appointment), 2);

        $invoice = Invoice::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'appointment_id' => $appointment?->id,
            'status' => InvoiceStatus::Draft,
            'total_amount' => $totalAmount,
            // Eksplicitno, ne oslanjanje na DB DEFAULT 'BAM' (db/schema.sql sekcija 09): bez ovoga
            // $invoice->currency ostaje NULL u memoriji nakon create() (Eloquent ne re-cita DB
            // default nakon insert-a), sto je PaymentService::record() prenosio dalje u
            // payments.currency (NOT NULL) i pucalo QueryException-om.
            'currency' => 'BAM',
        ]);

        $invoice = $this->transition($invoice, InvoiceStatus::Issued, ['issued_at' => CarbonImmutable::now()]);

        // Termin sa uplacenim depozitom: uplata depozita se prebacuje na ovaj racun (T-10).
        if ($appointment instanceof Appointment) {
            app(DepositService::class)->applyToInvoice($invoice);
        }

        return $invoice;
    }

    /**
     * Racun na jedan iznos bez stavki cjenovnika (npr. depozit pri rezervaciji). Isto kao issue():
     * nastaje u `draft`, odmah prelazi u `issued`.
     *
     * @param  numeric-string  $amount
     */
    public function issueAmount(
        Organization $organization,
        PatientIdentity $patient,
        ?Appointment $appointment,
        string $amount,
        string $currency,
    ): Invoice {
        $invoice = Invoice::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'appointment_id' => $appointment?->id,
            'status' => InvoiceStatus::Draft,
            'total_amount' => $amount,
            'currency' => $currency,
        ]);

        return $this->transition($invoice, InvoiceStatus::Issued, ['issued_at' => CarbonImmutable::now()]);
    }

    public function markPaid(Invoice $invoice): Invoice
    {
        // Fiskalizacija se desava kad je faktura stvarno naplacena, ne pri izdavanju (FR-007).
        // Adapter je ubrizgan preko interfejsa (isti obrazac kao GeocoderInterface u Directory
        // domenu) — regionalni FiscalizationRouter zamjenjuje NullFiscalizationAdapter u
        // AppServiceProvider bindu BEZ izmjene ovog poziva.
        //
        // Prelaz u 'paid' i fiskalizacija su u ISTOJ transakciji, namjerno: ako fiskalizacija ne
        // uspije, prelaz se vraca i faktura ostaje 'issued'. Alternativa (commit 'paid' pa pustiti
        // izuzetak) proizvela bi placenu a nefiskalizovanu fakturu — neprijavljen promet koji se
        // otkriva u poreskoj kontroli, ne u monitoringu. Pad naplate je manje zlo i ponovljiv je
        // (issued -> paid je i dalje dozvoljen prelaz).
        //
        // NAPOMENA: nakon neuspjeha, ova $invoice instanca u MEMORIJI nosi status 'paid' iako je u
        // bazi rollback vratio 'issued' (Eloquent ne poznaje rollback) — pozivalac koji hvata
        // izuzetak mora ponovo procitati red, ne vjerovati instanci.
        //
        // Kolone za fiskalni trag (fiscal_receipt_number, fiscal_jurisdiction, fiscalized_at,
        // fiscal_payload) postoje od migracije 0001_01_01_000016 i upisuje ih FiscalizationRouter,
        // ne ovaj servis — router je jedini koji zna jurisdikciju i drzi red zakljucanim radi
        // idempotentnosti.
        return DB::transaction(function () use ($invoice): Invoice {
            $invoice = $this->transition($invoice, InvoiceStatus::Paid);

            $this->fiscalizationAdapter->issueFiscalReceipt($invoice);

            return $invoice;
        });
    }

    public function void(Invoice $invoice): Invoice
    {
        return $this->transition($invoice, InvoiceStatus::Void);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function transition(Invoice $invoice, InvoiceStatus $newStatus, array $extra = []): Invoice
    {
        $allowed = self::ALLOWED_TRANSITIONS[$invoice->status->value];

        if (! in_array($newStatus->value, $allowed, true)) {
            throw InvalidInvoiceTransitionException::forStatuses($invoice->status, $newStatus);
        }

        $invoice->forceFill([...$extra, 'status' => $newStatus])->save();

        return $invoice;
    }

    /**
     * @param  list<string>  $priceItemIds
     * @return numeric-string
     */
    private function sumPriceItems(Organization $organization, array $priceItemIds): string
    {
        if ($priceItemIds === []) {
            return '0.00';
        }

        // AGENTS.md pravilo 2: eksplicitan organization_id uz svaki tenant-scoped upit, ne
        // oslanjanje samo na BelongsToTenant global scope.
        $priceItems = PriceItem::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $priceItemIds)
            ->get();

        $total = '0.00';

        foreach ($priceItems as $priceItem) {
            if ($priceItem->price_type !== PriceType::Fixed) {
                throw IndeterminatePriceItemException::forPriceItem($priceItem);
            }

            // amount_min je nullable u tipu kolone (decimal cast), iako CHECK constraint
            // garantuje da je POSTAVLJEN za 'fixed' stavke — is_numeric() ovdje suzava mixed/
            // string na numeric-string kako bcadd() ocekuje (PHPStan max nivo), umjesto da se
            // (string) cast oslanja na garanciju koju sam tip ne izrazava.
            $amountMin = $priceItem->amount_min;
            if (! is_numeric($amountMin)) {
                throw IndeterminatePriceItemException::forPriceItem($priceItem);
            }

            $total = bcadd($total, $amountMin, 2);
        }

        return $total;
    }

    /**
     * Cijena izabrane varijante usluge termina (service_variants.price_amount), ili 0.00 kad termin nema varijantu ili
     * varijanta nema cijenu. Cita se eksplicitno po organizaciji (AGENTS.md pravilo 2).
     *
     * @return numeric-string
     */
    public static function variantAmount(Organization $organization, ?Appointment $appointment): string
    {
        if (! $appointment instanceof Appointment || $appointment->service_variant_id === null) {
            return '0.00';
        }

        $amount = ServiceVariant::query()
            ->where('organization_id', $organization->id)
            ->whereKey($appointment->service_variant_id)
            ->value('price_amount');

        return is_numeric($amount) ? bcadd((string) $amount, '0', 2) : '0.00';
    }
}
