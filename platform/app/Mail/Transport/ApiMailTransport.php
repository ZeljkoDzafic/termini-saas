<?php

declare(strict_types=1);

namespace App\Mail\Transport;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Osnova za provajdere koji NEMAJU Symfony transport bridge u ovom repou (SendGrid, Brevo,
 * Mailchimp Transactional, i — u ovoj instalaciji — Mailgun). Svaki od njih ima obican REST
 * endpoint, pa se salje kroz Laravel `Http` klijent (Guzzle, vec prisutan) umjesto da se u
 * composer.json dodaje po jedan paket na provajdera.
 *
 * Zasto je greska namjerno "tiha" prema logu: `TransportException` poruka sadrzi SAMO ime
 * provajdera i HTTP status, nikad tijelo odgovora. Provajderi u tijelu greske umiju vratiti
 * djelove poslate poruke (odbijeni primalac, echo subject-a, ponekad i dio sadrzaja), a ta poruka
 * zavrsi u aplikacionom logu preko Laravel handler-a — sto je tacno ono sto AGENTS.md pravilo 7
 * zabranjuje. Detaljan razlog odbijanja operator gleda u dashboardu provajdera.
 *
 * FAILURE/BOUNCE VIDLJIVOST U `notification_log` (dokumentovano, NIJE implementirano ovdje):
 * ovaj sloj vidi samo sinhroni ishod HTTP poziva — 2xx znaci "provajder je primio poruku u red",
 * ne "poruka je dostavljena". Trajni bounce, spam complaint i suppression stizu minutama kasnije,
 * samo kao webhook. Predvidjeni put je: (1) transport upisuje `provider_message_id` iz odgovora
 * (SendGrid `X-Message-Id`, Brevo `messageId`, Mandrill `_id`, Mailgun `id`) na `SentMessage` preko
 * `setMessageId()`, a `notification_log.provider_message_id` se puni tom vrijednoscu u trenutku
 * slanja uz `status='sent'`; (2) sinhrono odbijanje (4xx/5xx) baca `TransportException`, koji
 * pozivalac hvata i upisuje `status='failed'` uz `error` = ime provajdera + HTTP status (bez
 * sadrzaja poruke); (3) asinhroni bounce/complaint dolazi na jedan javni webhook endpoint po
 * provajderu, koji verifikuje potpis (SendGrid ECDSA `X-Twilio-Email-Event-Webhook-Signature`,
 * Brevo/Mandrill dijeljeni tajni kljuc ili IP allowlist), nadje red po `provider_message_id` i
 * prepise `status` u `bounced`/`complained`/`delivered` uz `error` = provajderov kod (npr.
 * `5.1.1`), nikad provajderov puni tekst. Kljucna posljedica po sablonu: dok webhook ne postoji,
 * `notification_log.status='sent'` NE SMIJE se citati kao dokaz dostave nigdje u proizvodu.
 */
abstract class ApiMailTransport extends AbstractTransport
{
    /**
     * @param  non-empty-string  $apiKey
     * @param  non-empty-string  $baseUrl  bez zavrsne kose crte
     */
    public function __construct(
        protected readonly string $apiKey,
        protected readonly string $baseUrl,
        protected readonly int $timeoutSeconds = 15,
    ) {
        parent::__construct();
    }

    /**
     * Puni URL na koji ovaj transport salje poruku. Testovi ga porede znak-za-znak, pa je ovo
     * jedina tacka istine za endpoint (ne sastavlja se ad hoc unutar dispatch()).
     */
    abstract public function endpoint(): string;

    abstract public function __toString(): string;

    protected function doSend(SentMessage $message): void
    {
        $payload = ApiEmailPayload::fromSentMessage($message);

        try {
            $response = $this->dispatch($message, $payload);
        } catch (ConnectionException $exception) {
            // Namjerno bez $exception->getMessage() u tekstu: Guzzle poruka umije sadrzati puni URL
            // sa upitom, a getPrevious() cuva original za lokalni debug bez upisa u log.
            throw new TransportException(
                sprintf('Mail transport [%s]: veza sa API-jem nije uspostavljena.', (string) $this),
                0,
                $exception,
            );
        }

        if ($response->failed()) {
            throw new TransportException(sprintf(
                'Mail transport [%s]: provajder je odbio poruku (HTTP %d).',
                (string) $this,
                $response->status(),
            ));
        }

        $this->assertAccepted($response);

        $providerMessageId = $this->providerMessageId($response);

        if ($providerMessageId !== null && $providerMessageId !== '') {
            // Jedina veza izmedju naseg zapisa i provajderovog reda; bez nje bounce webhook ne bi
            // imao po cemu da nadje red u notification_log (vidi docblock klase).
            $message->setMessageId($providerMessageId);
        }
    }

    abstract protected function dispatch(SentMessage $message, ApiEmailPayload $payload): Response;

    /**
     * Provajderi kojima 2xx ne znaci prihvatanje (Mandrill vraca 200 i za `rejected` primaoca)
     * ovdje bacaju `TransportException`. Podrazumijevano je HTTP status jedini signal.
     *
     * @throws TransportException
     */
    protected function assertAccepted(Response $response): void
    {
        // Namjerno prazno — vidi override u MailchimpTransactionalApiTransport.
    }

    /**
     * Identifikator poruke kod provajdera; null kad ga provajder ne vrati (nije greska).
     */
    abstract protected function providerMessageId(Response $response): ?string;

    protected function request(): PendingRequest
    {
        return Http::timeout($this->timeoutSeconds)
            ->connectTimeout($this->timeoutSeconds)
            ->acceptJson();
    }

    /**
     * Odbacuje prazne liste prije slanja: SendGrid i Brevo vracaju 400 na `"cc": []` odnosno
     * `"attachment": []`, pa se opciona polja izostavljaju umjesto da se posalju prazna.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    protected function withoutEmptyValues(array $body): array
    {
        return array_filter(
            $body,
            static fn (mixed $value): bool => $value !== null && $value !== [] && $value !== '',
        );
    }
}
