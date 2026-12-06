<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\Exceptions\ChannelDeliveryFailedException;
use App\Domain\Notifications\Exceptions\ChannelNotConfiguredException;
use App\Domain\Notifications\MessageDispatchReference;
use App\Domain\Notifications\MessagingChannel;
use App\Domain\Notifications\OutboundMessage;
use App\Domain\Notifications\ProviderResponse;
use App\Enums\NotificationChannel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Viber Business Messages: `POST https://chatapi.viber.com/pa/send_message`, header
 * `X-Viber-Auth-Token`, tijelo `{receiver, type:'text', text, sender:{name}}`.
 *
 * STO OVO TRAZI PRIJE PRODUKCIJE (nista od ovoga nije u dosegu koda):
 *  1. VIBER PARTNER/BUSINESS RACUN. Viber ne dozvoljava komercijalno slanje sa obicnog naloga —
 *     potreban je odobren Public Account / Business account, a u praksi se u regionu ide kroz
 *     ovlascenog Viber partnera (aggregator: Infobip, Sinch, Route Mobile...). Odobrenje trazi
 *     naziv brenda, opis slucaja upotrebe i verifikaciju firme. TO JE TUDJE ODOBRENJE, ne
 *     konfiguracija — dok ne prodje, kanal ostaje `enabled=false`.
 *  2. NAPLATA. Business poruke se placaju po poruci (jeftinije od SMS-a, ali nije besplatno kao
 *     Telegram) i cijena zavisi od zemlje primaoca i tipa poruke (transakciona vs promotivna).
 *  3. `sender.name` mora odgovarati odobrenom imenu Public Account-a, inace Viber odbija poruku.
 *
 * VAZNO O `receiver` (najcesca greska u integraciji): na `chatapi.viber.com/pa/*` endpointu
 * `receiver` je VIBER-OV subscriber ID, NIJE broj telefona — dobija se iz webhook dogadjaja
 * (`conversation_started`/`subscribed`) kad korisnik prvi kontaktira Public Account. Adresiranje
 * BROJEM TELEFONA postoji samo na Business Messages/partner API-ju (aggregator endpoint). Zato
 * PatientChannelIdentityDirectory za viber cita ISKLJUCIVO `patient_channel_identities`
 * (channel='viber') i NE izvodi identifikator iz telefona: koji od dva oblika je ispravan zavisi od
 * ugovorenog puta iz tacke 1, a upis pogresnog oblika bi znacio tiho neuspjelo slanje.
 *
 * Viber vraca HTTP 200 i za logicke greske — uspjeh je `status: 0` u tijelu, sve ostalo je odbijanje.
 */
final readonly class ViberChannel implements MessagingChannel
{
    use GuardsHttpTransport;

    public const string CHANNEL_KEY = 'viber';

    public function __construct(
        private string $authToken,
        private string $senderName,
        private string $baseUrl = 'https://chatapi.viber.com',
        private int $timeoutSeconds = 10,
        private int $retryAttempts = 1,
        private int $retryDelayMilliseconds = 0,
    ) {}

    public function key(): string
    {
        return self::CHANNEL_KEY;
    }

    public function notificationChannel(): NotificationChannel
    {
        return NotificationChannel::Viber;
    }

    public function isConfigured(): bool
    {
        return trim($this->authToken) !== '' && trim($this->senderName) !== '' && trim($this->baseUrl) !== '';
    }

    /**
     * @param  string  $recipient  Viber subscriber ID (ili E.164 broj na partner API-ju) — vidi
     *                             klasni komentar; nikad se ne loguje
     */
    public function send(string $recipient, OutboundMessage $message): MessageDispatchReference
    {
        if (! $this->isConfigured()) {
            throw ChannelNotConfiguredException::forChannel(self::CHANNEL_KEY);
        }

        $response = $this->guardTransport(self::CHANNEL_KEY, fn (): Response => Http::withHeaders(['X-Viber-Auth-Token' => $this->authToken])
            ->asJson()
            ->timeout($this->timeoutSeconds)
            ->retry($this->retryAttempts, $this->retryDelayMilliseconds, throw: false)
            ->post(rtrim($this->baseUrl, '/').'/pa/send_message', [
                'receiver' => $recipient,
                'type' => 'text',
                'text' => $message->text,
                'sender' => [
                    'name' => $this->senderName,
                ],
            ]));

        if ($response->failed()) {
            throw ChannelDeliveryFailedException::forHttpStatus(self::CHANNEL_KEY, $response->status());
        }

        $payload = $response->json();
        $providerStatus = ProviderResponse::intAt($payload, ['status']);

        // `status: 0` = ok. Sve ostalo (1 = invalid url, 2 = invalid auth token, 3 = bad data,
        // 5 = receiver not subscribed, 12 = rate limit...) je odbijanje. `status_message` se
        // NAMJERNO ne prenosi u izuzetak — moze sadrzavati primaoca.
        if ($providerStatus !== 0) {
            throw ChannelDeliveryFailedException::forProviderRejection(
                self::CHANNEL_KEY,
                $providerStatus === null ? 'missing_status' : (string) $providerStatus,
            );
        }

        return new MessageDispatchReference(
            providerMessageId: ProviderResponse::stringAt($payload, ['message_token']) ?? self::CHANNEL_KEY.'-accepted',
            sentAt: CarbonImmutable::now(),
        );
    }
}
