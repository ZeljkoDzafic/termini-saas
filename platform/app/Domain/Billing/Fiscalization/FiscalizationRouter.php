<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\Exceptions\InvoiceAlreadyFiscalizedException;
use App\Domain\Billing\Exceptions\UnsupportedFiscalJurisdictionException;
use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\FiscalPayload;
use App\Domain\Billing\FiscalReceiptReference;
use App\Enums\FiscalJurisdiction;
use App\Models\Invoice;
use App\Models\Organization;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Jedina implementacija FiscalizationAdapter-a koja se binduje u produkciji (zamjenjuje
 * NullFiscalizationAdapter u App\Providers\AppServiceProvider). Sama ne govori ni jedan fiskalni
 * protokol — odredi jurisdikciju organizacije, delegira na tacan jurisdikcijski adapter, i upise
 * fiskalni trag na fakturu.
 *
 * Cetiri odluke koje su ovdje, a ne u adapterima:
 *
 *  1. FAIL-CLOSED rutiranje. Nepoznata ili nekonfigurisana jurisdikcija baca izuzetak
 *     (UnsupportedFiscalJurisdictionException / FiscalJurisdictionNotConfiguredException), NIKAD
 *     tihi no-op. Placena a nefiskalizovana faktura je poreski prekrsaj koji se otkriva u kontroli,
 *     a ne u monitoringu — pa je pad naplate manje zlo od tiho neprijavljenog prometa.
 *
 *  2. IDEMPOTENTNOST U KODU, ne samo u indeksu. Unique indeks `idx_invoices_fiscal_receipt`
 *     (fiscal_jurisdiction, fiscal_receipt_number) hvata samo slucaj kad provajder vrati ISTI broj.
 *     Fiskalni uredjaj po prirodi vraca NOVI broj za svaki poziv, pa bi drugi poziv bez ove
 *     provjere prosao i indeks i bazu — a to je dvostruko prijavljen promet. Provjera se radi POD
 *     `SELECT ... FOR UPDATE` (lockForUpdate) da dva paralelna workera ne prodju oba.
 *
 *  3. Fiskalizacija i upis fiskalnog traga su u ISTOJ transakciji. Poznato ogranicenje: HTTP poziv
 *     fiskalnom uredjaju se izvrsava dok je red fakture zakljucan, i ako se transakcija prekine
 *     NAKON uspjesnog poziva a PRIJE commita, racun je fiskalizovan kod poreske uprave a nije
 *     evidentiran kod nas. Bez dodatne kolone tipa "fiscalization_in_progress" (nema je u semi) to
 *     se ne moze potpuno eliminisati — zato je ovaj slucaj SVJESNO PRIJAVLJEN kao potreba za
 *     rekonsilijacijom (uporediti dnevni izvjestaj uredjaja sa `invoices.fiscalized_at`), ne
 *     precutan. Timeout poziva je ogranicen konfiguracijom (`timeout_seconds`) da lock ne traje
 *     neograniceno.
 *
 *  4. Provjera da adapter vrati jurisdikciju za koju je pitan — inace bi pogresno bindovan adapter
 *     tiho upisao promet pod pogresnu poresku upravu.
 */
final class FiscalizationRouter implements FiscalizationAdapter
{
    /**
     * Eksplicitna mapa, ne autodiscovery: adapter za poresku upravu se ne smije "pojaviti" zato sto
     * je neko dodao klasu u namespace.
     *
     * @var array<value-of<FiscalJurisdiction>, class-string<HttpFiscalizationAdapter>>
     */
    private const array ADAPTERS = [
        'ba-fbih' => FbihFiscalizationAdapter::class,
        'ba-srp' => RepublikaSrpskaFiscalizationAdapter::class,
        'rs' => SerbiaFiscalizationAdapter::class,
        'mk' => NorthMacedoniaFiscalizationAdapter::class,
    ];

    public function __construct(
        private readonly Container $container,
        private readonly FiscalJurisdictionResolver $resolver,
    ) {}

    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference
    {
        return DB::transaction(function () use ($invoice): FiscalReceiptReference {
            $locked = $this->lockInvoice($invoice);

            $this->assertNotAlreadyFiscalized($locked);

            $organization = $this->organizationFor($locked);
            $jurisdiction = $this->resolver->resolve($organization);
            $adapter = $this->adapterFor($jurisdiction);

            $reference = $adapter->issueFiscalReceipt($locked);

            if ($reference->jurisdiction !== $jurisdiction) {
                throw new RuntimeException(sprintf(
                    "Adapter %s je za jurisdikciju '%s' vratio referencu sa jurisdikcijom '%s'. ".
                    'Upis je prekinut — pogresna jurisdikcija znaci promet prijavljen pogresnom '.
                    'poreskom organu.',
                    $adapter::class,
                    $jurisdiction->value,
                    // `->` a ne `?->` unutar `??`: `??` koristi isset() semantiku, pa null
                    // jurisdikcija vec daje 'NULL' — nullsafe bi tu bio mrtav kod.
                    $reference->jurisdiction->value ?? 'NULL',
                ));
            }

            $this->persistFiscalTrace($locked, $reference, $jurisdiction);

            // Pozivalac (npr. InvoiceService::markPaid) drzi SVOJU instancu istog reda — bez ovoga
            // bi mu u memoriji faktura ostala bez fiskalnih kolona iako su u bazi upisane.
            // Poredjenje je po identitetu objekta (!==), ne Model::isNot() — isNot() poredi kljuc i
            // tabelu, pa bi za dvije instance ISTOG reda uvijek vratio false i sinhronizacija se
            // nikad ne bi izvrsila.
            if ($invoice !== $locked) {
                $invoice->setRawAttributes($locked->getAttributes(), true);
            }

            return $reference;
        });
    }

    /**
     * @throws UnsupportedFiscalJurisdictionException
     */
    public function jurisdictionFor(Organization $organization): FiscalJurisdiction
    {
        return $this->resolver->resolve($organization);
    }

    /**
     * Javno namjerno: testovi i dijagnostika moraju moci dokazati KOJI adapter jurisdikcija dobija,
     * bez pravljenja mreznog poziva.
     */
    public function adapterFor(FiscalJurisdiction $jurisdiction): HttpFiscalizationAdapter
    {
        // Bez rucne `instanceof` provjere namjerno: tip adaptera je garantovan na DVA mjesta koja se
        // ne mogu zaobici — ADAPTERS je class-string<HttpFiscalizationAdapter> mapa (svaka nova
        // vrijednost u njoj puca u statickoj analizi), a deklarisan return tip ove metode bi na
        // pogresno bindovan kontejner pao TypeError-om prije nego bi ijedan promet bio prijavljen.
        // Provjera je zato bila mrtav kod koji je samo ponavljao vec izvrsenu garanciju.
        return $this->container->make(self::ADAPTERS[$jurisdiction->value]);
    }

    private function lockInvoice(Invoice $invoice): Invoice
    {
        // AGENTS.md pravilo 2: eksplicitan organization_id uz tenant-scoped upit, ne oslanjanje na
        // BelongsToTenant global scope.
        $locked = Invoice::query()
            ->where('organization_id', $invoice->organization_id)
            ->whereKey($invoice->getKey())
            ->lockForUpdate()
            ->first();

        if (! $locked instanceof Invoice) {
            throw new RuntimeException(sprintf(
                'Faktura %s nije nadjena u organizaciji %s pri fiskalizaciji.',
                $invoice->id,
                $invoice->organization_id,
            ));
        }

        return $locked;
    }

    private function assertNotAlreadyFiscalized(Invoice $invoice): void
    {
        if ($invoice->fiscal_receipt_number !== null || $invoice->fiscalized_at !== null) {
            throw InvoiceAlreadyFiscalizedException::forInvoice($invoice);
        }
    }

    private function organizationFor(Invoice $invoice): Organization
    {
        $organization = Organization::query()->whereKey($invoice->organization_id)->first();

        if (! $organization instanceof Organization) {
            throw new RuntimeException(sprintf(
                'Organizacija %s fakture %s nije nadjena — fiskalna jurisdikcija se ne moze odrediti.',
                $invoice->organization_id,
                $invoice->id,
            ));
        }

        return $organization;
    }

    private function persistFiscalTrace(
        Invoice $invoice,
        FiscalReceiptReference $reference,
        FiscalJurisdiction $jurisdiction,
    ): void {
        // Sve cetiri kolone se upisuju zajedno — polufiskalizovan red (broj bez vremena ili bez
        // jurisdikcije) bio bi nemoguc za reviziju. `fiscal_payload` nikad ne ostaje NULL: ako
        // adapter ne vrati payload, cuva se minimalni trag (jurisdikcija + broj), nikad prazno.
        $payload = $reference->payload ?? FiscalPayload::fromArray([
            'jurisdiction' => $jurisdiction->value,
            'invoice_id' => $invoice->id,
            'receipt_number' => $reference->reference,
        ]);

        $invoice->forceFill([
            'fiscal_receipt_number' => $reference->reference,
            'fiscal_jurisdiction' => $jurisdiction,
            'fiscalized_at' => $reference->issuedAt,
            'fiscal_payload' => $payload->toArray(),
        ])->save();
    }
}
