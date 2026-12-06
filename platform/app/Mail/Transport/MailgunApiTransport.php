<?php

declare(strict_types=1);

namespace App\Mail\Transport;

use Illuminate\Http\Client\Response;
use Symfony\Component\Mailer\SentMessage;

/**
 * Mailgun Messages API — `POST /v3/<domen>/messages.mime`, HTTP Basic autorizacija sa korisnickim
 * imenom `api` i API kljucem kao lozinkom.
 *
 * ZASTO SOPSTVENI TRANSPORT, iako Laravel IMA `mailgun` drajver: `MailManager::createMailgunTransport()`
 * instancira `Symfony\Component\Mailer\Bridge\Mailgun\Transport\MailgunTransportFactory`, a paket
 * `symfony/mailgun-mailer` NIJE instaliran u ovom repou (`vendor/symfony/` sadrzi samo `mailer`;
 * nema ni `symfony/http-client` koji bridge trazi). Ugradjen drajver bi bacio "Class not found",
 * pa je `mailgun` ime registrovano kroz `Mail::extend()` — `MailManager::createSymfonyTransport()`
 * provjerava `customCreators` PRIJE `create<Name>Transport()` metode, tako da nas transport
 * pobjedjuje bez ikakve izmjene u composer.json.
 *
 * ZASTO `messages.mime` A NE `messages`: MIME varijanta salje vec sastavljenu poruku kao fajl, pa
 * su prilozi, inline slike, alternativna tijela i custom zaglavlja prenijeti bit-za-bit, bez
 * rekonstrukcije. Jedina cijena je multipart zahtjev umjesto JSON-a.
 *
 * EU regija: Mailgun ima odvojen host `api.eu.mailgun.net` za nalog kreiran u EU. Zbog GDPR-a i
 * regiona u kojem platforma radi (docs/security/SECURITY-PRIVACY.md), EU host je u `.env.example`
 * naveden kao preporucen — bira se `MAILGUN_ENDPOINT`, bez izmjene koda.
 */
final class MailgunApiTransport extends ApiMailTransport
{
    /**
     * @param  non-empty-string  $apiKey
     * @param  non-empty-string  $baseUrl
     * @param  non-empty-string  $domain
     */
    public function __construct(
        string $apiKey,
        string $baseUrl,
        private readonly string $domain,
        int $timeoutSeconds = 15,
    ) {
        parent::__construct($apiKey, $baseUrl, $timeoutSeconds);
    }

    public function endpoint(): string
    {
        return $this->baseUrl.'/v3/'.$this->domain.'/messages.mime';
    }

    public function __toString(): string
    {
        return 'mailgun';
    }

    protected function dispatch(SentMessage $message, ApiEmailPayload $payload): Response
    {
        $recipients = array_merge(
            array_column($payload->to, 'email'),
            array_column($payload->cc, 'email'),
            array_column($payload->bcc, 'email'),
        );

        return $this->request()
            ->withBasicAuth('api', $this->apiKey)
            ->attach('message', $message->toString(), 'message.mime')
            ->post($this->endpoint(), [
                // Mailgun uzima stvarne primaoce iz ovog polja (envelope), ne iz MIME zaglavlja —
                // zato bcc radi ispravno: adresa je u envelope-u, a ne u vidljivim zaglavljima.
                'to' => implode(',', $recipients),
            ]);
    }

    protected function providerMessageId(Response $response): ?string
    {
        $id = $response->json('id');

        return is_string($id) ? $id : null;
    }
}
