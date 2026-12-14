<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\FiscalJurisdictionNotConfiguredException;
use App\Domain\Billing\Exceptions\FiscalPayloadNotAllowedException;
use App\Domain\Billing\Exceptions\InvoiceAlreadyFiscalizedException;
use App\Domain\Billing\Exceptions\UnsupportedFiscalJurisdictionException;
use App\Domain\Billing\Fiscalization\FbihFiscalizationAdapter;
use App\Domain\Billing\Fiscalization\FiscalizationRouter;
use App\Domain\Billing\Fiscalization\NorthMacedoniaFiscalizationAdapter;
use App\Domain\Billing\Fiscalization\RepublikaSrpskaFiscalizationAdapter;
use App\Domain\Billing\Fiscalization\SerbiaFiscalizationAdapter;
use App\Domain\Billing\FiscalPayload;
use App\Domain\Billing\InvoiceService;
use App\Enums\FiscalJurisdiction;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Fiscal\Exceptions\FiscalNotAvailableException;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PriceItemFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Regionalna fiskalizacija (FBiH, Republika Srpska, Srbija, Sjeverna Makedonija).
 *
 * Sest stvari koje ovaj test dokazuje, sve sa poreskom ili ustavnom posljedicom:
 *
 *  1. FiscalizationRouter bira TACAN adapter za svaku od cetiri jurisdikcije (pogresan adapter =
 *     promet prijavljen pogresnom poreskom organu).
 *  2. Nepoznata jurisdikcija — ukljucujuci Brcko distrikt (BA-BRC), koji NIJE u
 *     invoices.fiscal_jurisdiction CHECK listi — baca izuzetak, i faktura NE ostaje tiho
 *     nefiskalizovana: prelaz u 'paid' se vrati, sve cetiri fiskalne kolone ostanu NULL, i nijedan
 *     HTTP poziv se ne posalje.
 *  3. Uspjesna fiskalizacija upise SVE CETIRI kolone (broj, jurisdikcija, vrijeme, payload) —
 *     polufiskalizovan red bio bi nemoguc za reviziju.
 *  4. Dvostruka fiskalizacija istog racuna se odbija u KODU, ne samo unique indeksom (uredjaj bi na
 *     drugi poziv vratio NOVI broj, koji indeks ne bi prijavio — a to je dvostruko prijavljen
 *     promet).
 *  5. Svaki adapter pravi ocekivan HTTP zahtjev (Http::fake + Http::preventStrayRequests, nijedan
 *     stvaran mrezni poziv).
 *  6. USTAV §7: `fiscal_payload` (i izlazni HTTP zahtjev) NIKAD ne nose klinicki podatak, dokazano
 *     fakturom cija stavka cjenovnika u nazivu ima dijagnozu i anamnezu.
 *
 * Http::preventStrayRequests() je ukljucen u setUp za SVE testove ove klase: ako bilo koja buduca
 * izmjena uvede nefake-ovan poziv fiskalnom servisu, test pukne umjesto da tiho udari mrezu.
 */
final class FiscalizationTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    /**
     * Endpointi su RAZLICITI po jurisdikciji namjerno — to je ono sto testu 5 dozvoljava da po URL-u
     * dokaze KOJI je adapter stvarno pozvan, bez oslanjanja na internu strukturu routera.
     */
    private const string FBIH_ENDPOINT = 'https://fbih-fiskalni-uredjaj.test';

    private const string SRPSKA_ENDPOINT = 'https://rs-entitet-fiskalni-modul.test';

    private const string SERBIA_ENDPOINT = 'https://vpfr-suf.test';

    private const string MACEDONIA_ENDPOINT = 'https://mk-ujp-uredjaj.test';

    /**
     * Naziv stavke cjenovnika koji NAMJERNO nosi dijagnozu i anamnezu — realan slucaj, jer
     * `price_items.name` je slobodan tekst koji ordinacija sama unosi.
     */
    private const string CLINICAL_PRICE_ITEM_NAME =
        'Endodontsko lijecenje — dijagnoza: apikalni parodontitis, anamneza: hronicni bol 3 mjeseca';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->configureAllJurisdictions();
    }

    // -------------------------------------------------------------------------------------------
    // 1. Router bira ispravan adapter za svaku od cetiri jurisdikcije.
    // -------------------------------------------------------------------------------------------

    public function test_router_resolves_the_correct_jurisdiction_and_adapter_for_each_region(): void
    {
        $router = app(FiscalizationRouter::class);

        /** @var list<array{0: string, 1: string|null, 2: FiscalJurisdiction, 3: class-string}> $cases */
        $cases = [
            ['BA', 'BA-BIH', FiscalJurisdiction::BosniaFbih, FbihFiscalizationAdapter::class],
            ['BA', 'BA-SRP', FiscalJurisdiction::BosniaSrpska, RepublikaSrpskaFiscalizationAdapter::class],
            ['RS', null, FiscalJurisdiction::Serbia, SerbiaFiscalizationAdapter::class],
            ['MK', null, FiscalJurisdiction::NorthMacedonia, NorthMacedoniaFiscalizationAdapter::class],
        ];

        foreach ($cases as [$country, $subdivision, $expectedJurisdiction, $expectedAdapter]) {
            $organization = $this->makeOrganization([
                'country_code' => $country,
                'subdivision_code' => $subdivision,
            ]);

            $this->assertSame(
                $expectedJurisdiction,
                $router->jurisdictionFor($organization),
                sprintf('Pogresna jurisdikcija za %s/%s.', $country, $subdivision ?? 'NULL'),
            );

            $this->assertInstanceOf(
                $expectedAdapter,
                $router->adapterFor($expectedJurisdiction),
                sprintf('Pogresan adapter za jurisdikciju %s.', $expectedJurisdiction->value),
            );
        }

        // Nijedno rutiranje ne smije praviti mrezni poziv — rutiranje je odluka, ne integracija.
        Http::assertNothingSent();
    }

    public function test_bosnia_subdivision_decides_the_adapter_not_the_country_code(): void
    {
        $router = app(FiscalizationRouter::class);

        // Ista drzava, RAZLICITE poreske uprave — ovo je cijela poenta postojanja dva 'ba-*'
        // adaptera i kolone organizations.subdivision_code.
        $fbih = $this->makeOrganization(['country_code' => 'BA', 'subdivision_code' => 'BA-BIH']);
        $srpska = $this->makeOrganization(['country_code' => 'BA', 'subdivision_code' => 'BA-SRP']);

        $this->assertNotSame(
            $router->jurisdictionFor($fbih),
            $router->jurisdictionFor($srpska),
            'FBiH i RS moraju dati razlicite fiskalne jurisdikcije — fiskalizacija u BiH je entitetska.',
        );
    }

    // -------------------------------------------------------------------------------------------
    // 2. Nepoznata jurisdikcija: fail-closed, faktura NE ostaje tiho nefiskalizovana.
    // -------------------------------------------------------------------------------------------

    public function test_brcko_district_fails_closed_and_invoice_is_not_left_silently_unfiscalized(): void
    {
        // BA-BRC nije u invoices.fiscal_jurisdiction CHECK listi i nije implementiran. Brcko
        // distrikt ima sopstvenu poresku upravu; koji fiskalni sistem se tamo primjenjuje mora biti
        // potvrdjeno iz zvanicne dokumentacije, pa kod odbija da pretpostavi.
        $this->assertFailsClosedFor(
            $this->makeOrganization(['country_code' => 'BA', 'subdivision_code' => 'BA-BRC']),
            'Brcko',
        );
    }

    public function test_bosnia_without_subdivision_fails_closed(): void
    {
        // 'BA' bez entiteta NIJE dovoljna informacija — ne pretpostavlja se FBiH zato sto je veca.
        $this->assertFailsClosedFor(
            $this->makeOrganization(['country_code' => 'BA', 'subdivision_code' => null]),
            'subdivision_code=NULL',
        );
    }

    public function test_country_without_implemented_fiscalization_fails_closed(): void
    {
        // Platforma radi u Hrvatskoj (direktorij, booking), ali fiskalizacija tamo nije
        // implementirana — naplata sa fiskalnim racunom mora pasti, ne tiho proci.
        $this->assertFailsClosedFor(
            $this->makeOrganization(['country_code' => 'HR', 'subdivision_code' => null]),
            'country_code=HR',
        );
    }

    public function test_disabled_jurisdiction_fails_closed_instead_of_falling_back_to_a_local_reference(): void
    {
        Config::set('fiscalization.jurisdictions.rs.enabled', false);

        $organization = $this->makeOrganization(['country_code' => 'RS', 'subdivision_code' => null]);
        app(TenantContext::class)->set($organization->id);

        $service = new InvoiceService(app(FiscalizationRouter::class));
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, []);

        $this->expectException(FiscalJurisdictionNotConfiguredException::class);

        try {
            $service->markPaid($invoice);
        } finally {
            $fresh = $this->freshInvoice($invoice);

            $this->assertSame(InvoiceStatus::Issued, $fresh->status);
            $this->assertNull($fresh->fiscal_receipt_number);
            Http::assertNothingSent();
        }
    }

    // -------------------------------------------------------------------------------------------
    // 3. Uspjesna fiskalizacija upisuje sve cetiri kolone.
    // -------------------------------------------------------------------------------------------

    public function test_successful_fiscalization_persists_all_four_fiscal_columns(): void
    {
        $this->fakeAllProviders();

        $organization = $this->makeOrganization(['country_code' => 'RS', 'subdivision_code' => null]);
        app(TenantContext::class)->set($organization->id);

        $service = new InvoiceService(app(FiscalizationRouter::class));
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, []);

        $service->markPaid($invoice);

        $fresh = $this->freshInvoice($invoice);

        $this->assertSame(InvoiceStatus::Paid, $fresh->status);
        $this->assertSame('TEST-PFR-INVOICE-NUMBER', $fresh->fiscal_receipt_number);
        $this->assertSame(FiscalJurisdiction::Serbia, $fresh->fiscal_jurisdiction);
        $this->assertNotNull($fresh->fiscalized_at);
        $this->assertNotNull($fresh->fiscal_payload);
        $this->assertSame('rs', $fresh->fiscal_payload['jurisdiction'] ?? null);
        $this->assertSame('TEST-PFR-INVOICE-NUMBER', $fresh->fiscal_payload['receipt_number'] ?? null);

        // Instanca koju pozivalac drzi mora biti sinhronizovana, inace bi kod poslije markPaid()
        // mislio da faktura nije fiskalizovana.
        $this->assertSame('TEST-PFR-INVOICE-NUMBER', $invoice->fiscal_receipt_number);
    }

    public function test_serbia_persists_the_verification_link_and_signature_returned_by_the_pfr(): void
    {
        $this->fakeAllProviders();

        $organization = $this->makeOrganization(['country_code' => 'RS', 'subdivision_code' => null]);
        app(TenantContext::class)->set($organization->id);

        $service = new InvoiceService(app(FiscalizationRouter::class));
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, []);

        $service->markPaid($invoice);

        $payload = $this->freshInvoice($invoice)->fiscal_payload ?? [];

        // Srbija je jedina od cetiri jurisdikcije sa verifikacionim linkom (kupac skenira QR i
        // provjerava racun kod Poreske uprave) — zato se cuva.
        $this->assertSame('https://suf.purs.gov.rs/v/?vl=TEST-VERIFICATION', $payload['verification_url'] ?? null);
        $this->assertSame('TEST-SIGNATURE', $payload['signature'] ?? null);
    }

    // -------------------------------------------------------------------------------------------
    // 4. Dvostruka fiskalizacija se odbija.
    // -------------------------------------------------------------------------------------------

    public function test_second_fiscalization_of_the_same_invoice_is_refused_in_code(): void
    {
        $this->fakeAllProviders();

        $organization = $this->makeOrganization(['country_code' => 'RS', 'subdivision_code' => null]);
        app(TenantContext::class)->set($organization->id);

        $router = app(FiscalizationRouter::class);
        $service = new InvoiceService($router);
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, []);

        $service->markPaid($invoice);
        $this->assertSame('TEST-PFR-INVOICE-NUMBER', $this->freshInvoice($invoice)->fiscal_receipt_number);

        try {
            $router->issueFiscalReceipt($invoice);
            $this->fail('Druga fiskalizacija istog racuna mora biti odbijena — to je dvostruko prijavljen promet.');
        } catch (InvoiceAlreadyFiscalizedException) {
            // Ocekivano.
        }

        // Kljucni dio: drugi poziv nije ni STIGAO do fiskalnog uredjaja. Da je stigao, uredjaj bi
        // izdao NOVI racun (novi broj), unique indeks ga ne bi prijavio, i promet bi bio prijavljen
        // dva puta. Zato provjera mora biti u kodu, prije mreznog poziva.
        Http::assertSentCount(1);
        $this->assertSame('TEST-PFR-INVOICE-NUMBER', $this->freshInvoice($invoice)->fiscal_receipt_number);
    }

    // -------------------------------------------------------------------------------------------
    // 5. Svaki adapter pravi ocekivan HTTP zahtjev.
    // -------------------------------------------------------------------------------------------

    public function test_fbih_adapter_is_a_fail_closed_skeleton_that_sends_and_issues_nothing(): void
    {
        $organization = $this->makeOrganization(['country_code' => 'BA', 'subdivision_code' => 'BA-BIH']);
        app(TenantContext::class)->set($organization->id);

        $service = new InvoiceService(app(FiscalizationRouter::class));
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, []);

        try {
            $service->markPaid($invoice);
            $this->fail('FBiH nema podrzanu integraciju: markPaid mora pasti.');
        } catch (FiscalNotAvailableException) {
            // Ocekivano.
        }

        $fresh = $this->freshInvoice($invoice);
        $this->assertSame(InvoiceStatus::Issued, $fresh->status);
        $this->assertNull($fresh->fiscal_receipt_number);
        Http::assertNothingSent();
    }

    public function test_republika_srpska_legacy_sync_path_never_sends_anything(): void
    {
        // RS se fiskalizuje iskljucivo kroz OFS outbox (tests/Feature/Billing/OfsFiscalizationTest).
        // Stari sinkroni put (router) je fail-closed i ne pravi nikakav HTTP poziv, bez obzira na
        // to sto je stari konfiguracioni kljuc 'endpoint' postavljen.
        $organization = $this->makeOrganization(['country_code' => 'BA', 'subdivision_code' => 'BA-SRP']);
        app(TenantContext::class)->set($organization->id);

        $service = new InvoiceService(app(FiscalizationRouter::class));
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, []);

        $this->expectException(FiscalJurisdictionNotConfiguredException::class);

        try {
            $service->markPaid($invoice);
        } finally {
            $this->assertSame(InvoiceStatus::Issued, $this->freshInvoice($invoice)->status);
            Http::assertNothingSent();
        }
    }

    public function test_serbia_adapter_posts_a_signed_invoice_request_to_the_pfr(): void
    {
        $this->fiscalizeFor('RS', null);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            $items = $data['items'] ?? null;
            $item = is_array($items) && count($items) === 1 ? ($items[0] ?? null) : null;

            return $request->method() === 'POST'
                && $request->url() === self::SERBIA_ENDPOINT.'/api/v3/invoices'
                // Bezbjednosni header (PAC/PAK) — naziv je konfigurabilan jer tacan naziv nije
                // potvrdjen iz zvanicne dokumentacije.
                && $request->hasHeader('PAC', 'test-secure-element-pin')
                && ($data['invoiceType'] ?? null) === 'Normal'
                && ($data['transactionType'] ?? null) === 'Sale'
                && is_array($item)
                // §7: JEDNA genericka stavka, nikad naziv stavke cjenovnika.
                && ($item['name'] ?? null) === 'Usluga'
                && ($item['labels'] ?? null) === ['RS-VAT-LABEL-TBD'];
        });
    }

    public function test_north_macedonia_adapter_posts_to_the_configured_ujp_device(): void
    {
        $this->fiscalizeFor('MK', null);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === self::MACEDONIA_ENDPOINT.'/ujp/fiscal-receipts'
                && $request['device_id'] === 'MK-DEV-1'
                && $request['tax_number'] === 'MK4000000000001';
        });
    }

    // -------------------------------------------------------------------------------------------
    // 6. Ustav §7 — fiskalni payload nikad ne nosi klinicki podatak.
    // -------------------------------------------------------------------------------------------

    public function test_fiscal_payload_and_outgoing_request_never_carry_clinical_data(): void
    {
        $this->fakeAllProviders();

        // Srbija je najgori slucaj za §7: njen model zahtijeva STAVKE na racunu, pa je to
        // jurisdikcija u kojoj bi klinicki naziv stavke cjenovnika najlakse otisao drzavnom sistemu.
        $organization = $this->makeOrganization(['country_code' => 'RS', 'subdivision_code' => null]);
        app(TenantContext::class)->set($organization->id);

        $clinicalPriceItem = PriceItemFactory::new($organization, [
            'name' => self::CLINICAL_PRICE_ITEM_NAME,
            'amount_min' => '180.00',
        ]);

        $service = new InvoiceService(app(FiscalizationRouter::class));
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, [$clinicalPriceItem->id]);

        // Kontrola ispravnosti scenarija: faktura STVARNO nosi iznos te klinicki opisane stavke —
        // inace bi test dokazivao samo da prazna faktura nema klinickog podatka.
        $this->assertSame('180.00', (string) $invoice->total_amount);

        $service->markPaid($invoice);

        $forbidden = [
            self::CLINICAL_PRICE_ITEM_NAME,
            'dijagnoza',
            'anamneza',
            'apikalni parodontitis',
            'Endodontsko',
            $clinicalPriceItem->id,
        ];

        // (a) Ono sto je POSLANO poreskoj upravi.
        Http::assertSent(function (Request $request) use ($forbidden): bool {
            $body = (string) $request->body();

            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $needle,
                    $body,
                    sprintf('Izlazni fiskalni zahtjev sadrzi klinicki/nefiskalni podatak "%s" (Ustav §7).', $needle),
                );
            }

            return true;
        });

        // (b) Ono sto je UPISANO u invoices.fiscal_payload.
        $payload = $this->freshInvoice($invoice)->fiscal_payload ?? [];
        $this->assertNotSame([], $payload);

        $encodedPayload = (string) json_encode($payload);

        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsStringIgnoringCase(
                $needle,
                $encodedPayload,
                sprintf('invoices.fiscal_payload sadrzi klinicki/nefiskalni podatak "%s" (Ustav §7).', $needle),
            );
        }

        // Iznos i valuta SMIJU biti tamo — fiskalni racun bez iznosa nema smisla. §7 zabranjuje
        // klinicki sadrzaj, ne finansijski.
        $this->assertSame('180.00', $payload['total_amount'] ?? null);
    }

    public function test_fiscal_payload_allowlist_rejects_a_clinical_key_outright(): void
    {
        // Strukturna zastita, ne disciplinarna: da neko sutra doda 'diagnosis' u payload adaptera,
        // pukne odmah — a ne tek kad revizija primijeti klinicki podatak u jsonb koloni.
        $this->expectException(FiscalPayloadNotAllowedException::class);

        FiscalPayload::fromArray([
            'jurisdiction' => 'rs',
            'diagnosis' => 'apikalni parodontitis',
        ]);
    }

    public function test_fiscal_payload_allowlist_rejects_nested_structures(): void
    {
        // Ugnijezdena struktura je najlaksi nacin da cijeli objekat fakture/stavke tiho procuri.
        $this->expectException(FiscalPayloadNotAllowedException::class);

        FiscalPayload::fromArray([
            'receipt_number' => 'X-1',
            'provider_status' => ['items' => [self::CLINICAL_PRICE_ITEM_NAME]],
        ]);
    }

    // -------------------------------------------------------------------------------------------
    // Pomocne metode.
    // -------------------------------------------------------------------------------------------

    private function assertFailsClosedFor(Organization $organization, string $expectedMessageFragment): void
    {
        app(TenantContext::class)->set($organization->id);

        $service = new InvoiceService(app(FiscalizationRouter::class));
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, []);

        try {
            $service->markPaid($invoice);
            $this->fail('Nepodrzana fiskalna jurisdikcija mora baciti izuzetak, ne tiho preskociti fiskalizaciju.');
        } catch (UnsupportedFiscalJurisdictionException $exception) {
            $this->assertStringContainsString($expectedMessageFragment, $exception->getMessage());
        }

        $fresh = $this->freshInvoice($invoice);

        // Dokaz da faktura NIJE ostala tiho nefiskalizovana-a-placena: prelaz u 'paid' je vracen
        // (ista transakcija kao fiskalizacija), pa nema reda koji izgleda naplacen bez fiskalnog
        // racuna.
        $this->assertSame(InvoiceStatus::Issued, $fresh->status);
        $this->assertNull($fresh->fiscal_receipt_number);
        $this->assertNull($fresh->fiscal_jurisdiction);
        $this->assertNull($fresh->fiscalized_at);
        $this->assertNull($fresh->fiscal_payload);

        // I nijedan poziv nije otisao fiskalnom uredjaju.
        Http::assertNothingSent();
    }

    private function fiscalizeFor(string $countryCode, ?string $subdivisionCode): Invoice
    {
        $this->fakeAllProviders();

        $organization = $this->makeOrganization([
            'country_code' => $countryCode,
            'subdivision_code' => $subdivisionCode,
        ]);
        app(TenantContext::class)->set($organization->id);

        $service = new InvoiceService(app(FiscalizationRouter::class));
        $invoice = $service->issue($organization, PatientIdentity::create([]), null, []);

        return $service->markPaid($invoice);
    }

    private function freshInvoice(Invoice $invoice): Invoice
    {
        // AGENTS.md pravilo 2: eksplicitan organization_id, ne oslanjanje na global scope.
        $fresh = Invoice::query()
            ->where('organization_id', $invoice->organization_id)
            ->whereKey($invoice->getKey())
            ->first();

        $this->assertInstanceOf(Invoice::class, $fresh);

        return $fresh;
    }

    /**
     * Fake odgovori fiskalnih uredjaja/servisa. Nazivi polja odgovaraju onome sto adapteri CITAJU —
     * a to je, za sve cetiri jurisdikcije, NEPOTVRDJENA pretpostavka (vidi docblock svakog
     * adaptera). Ovaj fake dokazuje da je lanac ispravno povezan, NE da je protokol tacan.
     */
    private function fakeAllProviders(): void
    {
        Http::fake([
            self::FBIH_ENDPOINT.'/*' => Http::response([
                'receipt_number' => 'FBIH-0001',
                'device_serial' => 'FBIH-SERIAL-1',
                'counter' => 17,
                'status' => 'accepted',
            ]),
            self::SRPSKA_ENDPOINT.'/*' => Http::response([
                'receipt_number' => 'SRP-0001',
                'device_serial' => 'SRP-SERIAL-1',
                'counter' => 5,
                'status' => 'accepted',
            ]),
            self::SERBIA_ENDPOINT.'/*' => Http::response([
                'invoiceNumber' => 'TEST-PFR-INVOICE-NUMBER',
                'invoiceCounter' => '1/1PP',
                'sdcDateTime' => '2026-08-03T10:00:00+02:00',
                'signature' => 'TEST-SIGNATURE',
                'verificationUrl' => 'https://suf.purs.gov.rs/v/?vl=TEST-VERIFICATION',
                'verificationQRCode' => 'TEST-QR-BASE64',
                'journal' => 'TEST-JOURNAL',
                'requestedBy' => 'TEST-TIN',
            ]),
            self::MACEDONIA_ENDPOINT.'/*' => Http::response([
                'receipt_number' => 'MK-0001',
                'device_serial' => 'MK-SERIAL-1',
                'counter' => 3,
                'status' => 'accepted',
            ]),
        ]);
    }

    /**
     * Sve cetiri jurisdikcije ukljucene i konfigurisane, sa RAZLICITIM endpointima. Vrijednosti su
     * ocigledno sintetske ('-TBD' gdje tacna poreska vrijednost nije potvrdjena) — nijedna nije
     * stvaran kredencijal ni stvarna oznaka poreske stope.
     */
    private function configureAllJurisdictions(): void
    {
        Config::set('fiscalization.jurisdictions', [
            'ba-fbih' => [
                'enabled' => true,
                'endpoint' => self::FBIH_ENDPOINT,
                'timeout_seconds' => 5,
                'device_id' => 'FBIH-DEV-1',
                'tax_number' => '4200000000001',
                'tax_label' => 'FBIH-TAX-LABEL-TBD',
                'operator_id' => 'FBIH-OP-1',
                'business_unit' => 'FBIH-BU-1',
                'api_key' => 'test-key-fbih',
            ],
            'ba-srp' => [
                'enabled' => true,
                'endpoint' => self::SRPSKA_ENDPOINT,
                'timeout_seconds' => 5,
                'device_id' => 'SRP-DEV-1',
                'tax_number' => '4400000000001',
                'tax_label' => 'SRP-TAX-LABEL-TBD',
                'operator_id' => 'SRP-OP-1',
                'business_unit' => 'SRP-BU-1',
                'api_key' => 'test-key-srp',
            ],
            'rs' => [
                'enabled' => true,
                'pfr_type' => 'v-pfr',
                'endpoint' => self::SERBIA_ENDPOINT,
                'timeout_seconds' => 5,
                'tin' => '100000000',
                'security_header_name' => 'PAC',
                'secure_element_pin' => 'test-secure-element-pin',
                'vat_label' => 'RS-VAT-LABEL-TBD',
                'payment_type' => 'RS-PAYMENT-TYPE-TBD',
                'invoice_type' => 'Normal',
                'transaction_type' => 'Sale',
                'cashier_id' => 'RS-CASHIER-1',
                'generic_item_name' => 'Usluga',
            ],
            'mk' => [
                'enabled' => true,
                'endpoint' => self::MACEDONIA_ENDPOINT,
                'timeout_seconds' => 5,
                'device_id' => 'MK-DEV-1',
                'tax_number' => 'MK4000000000001',
                'tax_label' => 'MK-TAX-LABEL-TBD',
                'operator_id' => 'MK-OP-1',
                'business_unit' => 'MK-BU-1',
                'api_key' => 'test-key-mk',
            ],
        ]);
    }
}
