<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Billing\Exceptions\GatewayNotConfiguredException;
use App\Domain\Billing\Exceptions\UnknownPaymentGatewayException;
use App\Domain\Billing\Gateway\GatewayCallback;
use App\Domain\Billing\Gateway\GatewayCallbackOutcome;
use App\Domain\Billing\Gateway\GatewaySelector;
use App\Domain\Billing\Gateway\OnlinePaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Callback (webhook) platnog provajdera: `POST /webhooks/payments/{gateway}`.
 *
 * OVO JE NEAUTENTIKOVAN VANJSKI ZAHTJEV. Nema sesije, nema korisnika, nema tenant konteksta, nema
 * CSRF tokena — i svako na internetu ga moze poslati. Zbog toga su cetiri pravila ispod obavezna, a
 * ne stilska; svako od njih pokriva konkretan napad:
 *
 *  (a) POTPIS PRIJE STANJA. Verifikacija se radi PRVA, prije ijednog upita nad `payments` i prije
 *      ijedne izmjene. Nijedan podatak iz tijela zahtjeva se ne koristi dok potpis ne prodje (vidi
 *      MonriGateway::verifyCallback, gdje se i citanje polja radi iz istih bajtova koji su potpisani).
 *      Napad koji ovo sprjecava: "naplati mi fakturu" POST-om bez ikakve tajne.
 *
 *  (b) hash_equals, NIKAD `===`. Poredjenje potpisa u konstantnom vremenu — `===` nad stringovima
 *      izlazi na prvom razlicitom bajtu i time daje mjerljiv timing kanal kojim se ocekivani digest
 *      rekonstruise bajt po bajt. Implementirano u gateway klasama, jer su one te koje drze tajnu.
 *
 *  (c) IDEMPOTENTNOST. Monri i Skrill po dizajnu PONAVLJAJU callback dok ne dobiju HTTP 200, a
 *      napadac ga moze i namjerno reprodukovati. Isti callback dva puta ne smije ni duplirati
 *      naplatu ni ponovo tranzitirati red — to garantuje OnlinePaymentService::settle() (provjera
 *      `pending` stanja + `lockForUpdate` protiv trke), ne ovaj kontroler.
 *
 *  (d) NEMA ORAKULA POSTOJANJA. Autentican callback za referencu koja ne postoji vraca ISTI odgovor
 *      (200, prazno tijelo) kao uspjesna naplata. Da se razlikuje (404 ili druga poruka), ko god ima
 *      valjanu tajnu — ili prosto posmatra odgovore — mogao bi nabrajati koje reference/fakture
 *      postoje. Ni ishod naplate se ne vraca u odgovoru: SettlementOutcome ide samo u aplikacioni log.
 *
 * Razlika 400 vs 200 je namjerna i NIJE orakul: 400 znaci "potpis nije valjan", sto napadac koji
 * nema tajnu ionako zna o svom zahtjevu, dok bi vracanje 200 na neispravan potpis ucinilo stvarnu
 * pogresnu konfiguraciju (npr. rotiran `merchant_key`) potpuno nevidljivom u monitoringu.
 *
 * RUTA SE OVDJE NE REGISTRUJE — `routes/*` je van dosega; tacne linije za dodavanje su u izvjestaju.
 * Ruta MORA ici u `routes/api.php` (grupa bez CSRF-a i bez sesije), nikad u `routes/web.php`: web
 * grupa bi vanjski POST bez CSRF tokena odbila sa 419 i callback nikad ne bi stigao.
 */
final class PaymentCallbackController extends Controller
{
    public function __construct(
        private readonly GatewaySelector $selector,
        private readonly OnlinePaymentService $onlinePayments,
    ) {}

    public function __invoke(Request $request, string $gateway): Response
    {
        try {
            $paymentGateway = $this->selector->resolve($gateway);
        } catch (UnknownPaymentGatewayException|GatewayNotConfiguredException) {
            // Nepoznat ili nekonfigurisan provajder u putanji nije orakul nad fakturama — otkriva
            // samo koji su provajderi ukljuceni, sto je javno vidljivo iz same forme za placanje.
            // Namjerno se ne loguje tijelo zahtjeva.
            return new Response('', 404);
        }

        // (a) Potpis prvi. Ni jedan upit nad `payments` se ne izvrsava iznad ove linije.
        $result = $paymentGateway->verifyCallback(GatewayCallback::fromRequest($request));

        if ($result->outcome === GatewayCallbackOutcome::Unverified) {
            // Namjerno bez ijednog detalja u logu o tome STA nije proslo (ni potpis, ni referenca, ni
            // tijelo) — potpisi se nikad ne loguju (AGENTS.md pravilo 7), a i sam sadrzaj bi napadacu
            // koji ima pristup logu pomogao da kalibrise pokusaje.
            Log::warning('payment.callback.rejected', ['gateway' => $gateway]);

            return new Response('', 400);
        }

        // (c) Idempotentna izmjena stanja; (d) ishod ostaje samo u logu.
        $outcome = $this->onlinePayments->settle($result);

        // SettlementOutcome vrijednosti su bezbjedne za log: bez reference, iznosa, potpisa i licnog
        // podatka. Ovo je jedini nacin da se `unknown_reference`/`amount_mismatch` uopste primijeti u
        // produkciji, jer HTTP odgovor o njima namjerno ne govori nista.
        Log::info('payment.callback.settled', ['gateway' => $gateway, 'outcome' => $outcome->value]);

        // Uniforman odgovor za SVE autenticne callbackove. 200 je i protokolarni zahtjev: Skrill
        // ponavlja IPN do 10 puta dok ne dobije HTTP 200, Monri ponavlja periodicno.
        return new Response('', 200);
    }
}
