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
 * SMS preko Infobip API-ja: `POST {base_url}/sms/2/text/advanced`, header
 * `Authorization: App {api_key}`, tijelo `{messages:[{destinations:[{to}], from, text}]}`.
 *
 * ZADNJI je u kaskadi namjerno: SMS je najskuplji kanal po poruci (red velicine skuplji od Vibera i
 * WhatsApp-a, a Telegram je besplatan), ali ima najvecu dostupnost — radi bez interneta, bez
 * aplikacije i bez opt-ina u messaging platformu. Zato je fallback, ne primarni kanal (produktna
 * odluka 2026-08-03, vidi NotificationChannel::isOverTheTop()).
 *
 * KONFIGURACIJA KOJA NIJE OCIGLEDNA:
 *  1. `base_url` je SPECIFICAN ZA RACUN (npr. `https://xyz123.api.infobip.com`) i dobija se u
 *     Infobip portalu — nema univerzalnog default hosta, pa kanal bez njega ostaje nekonfigurisan.
 *  2. Autorizaciona shema je `App {api_key}` (Infobip-ov vlastiti prefiks), NIJE `Bearer`.
 *  3. `from` (alfanumericki sender ID, npr. "TerminiHub") mora biti registrovan kod operatera; u
 *     dijelu zemalja regiona neregistrovan sender se tiho zamijeni brojem ili poruka bude odbijena.
 *     Ovo je operativni zadatak sa provajderom, ne konfiguracija koda.
 *
 * Infobip je TRECI PROCESOR (broj telefona klijenta + cinjenica da ima termin) — trazi potpisan
 * DPA i unos u docs/security/DPIA.md § Records of Processing prije prve poruke.
 */
final readonly class SmsChannel implements MessagingChannel
{
    use GuardsHttpTransport;

    public const string CHANNEL_KEY = 'sms';

    /**
     * Infobip `status.groupId` vrijednosti koje znace da poruka NIJE prihvacena. 1 = PENDING i
     * 3 = DELIVERED su uspjeh; 2 = UNDELIVERABLE, 4 = EXPIRED, 5 = REJECTED nisu.
     *
     * @var list<int>
     */
    private const array REJECTED_GROUP_IDS = [2, 4, 5];

    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private string $senderId,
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
        return NotificationChannel::Sms;
    }

    public function isConfigured(): bool
    {
        return trim($this->apiKey) !== '' && trim($this->baseUrl) !== '' && trim($this->senderId) !== '';
    }

    /**
     * @param  string  $recipient  broj primaoca u E.164 (Infobip prihvata i bez '+'); nikad se ne
     *                             loguje ni upisuje u notification_log
     */
    public function send(string $recipient, OutboundMessage $message): MessageDispatchReference
    {
        if (! $this->isConfigured()) {
            throw ChannelNotConfiguredException::forChannel(self::CHANNEL_KEY);
        }

        $response = $this->guardTransport(self::CHANNEL_KEY, fn (): Response => Http::withHeaders(['Authorization' => 'App '.$this->apiKey])
            ->asJson()
            ->timeout($this->timeoutSeconds)
            ->retry($this->retryAttempts, $this->retryDelayMilliseconds, throw: false)
            ->post(rtrim($this->baseUrl, '/').'/sms/2/text/advanced', [
                'messages' => [[
                    'destinations' => [['to' => $recipient]],
                    'from' => $this->senderId,
                    'text' => $message->text,
                ]],
            ]));

        if ($response->failed()) {
            throw ChannelDeliveryFailedException::forHttpStatus(self::CHANNEL_KEY, $response->status());
        }

        $payload = $response->json();
        $groupId = ProviderResponse::intAt($payload, ['messages', 0, 'status', 'groupId']);

        if ($groupId !== null && in_array($groupId, self::REJECTED_GROUP_IDS, true)) {
            throw ChannelDeliveryFailedException::forProviderRejection(self::CHANNEL_KEY, 'group_'.$groupId);
        }

        return new MessageDispatchReference(
            providerMessageId: ProviderResponse::stringAt($payload, ['messages', 0, 'messageId']) ?? self::CHANNEL_KEY.'-accepted',
            sentAt: CarbonImmutable::now(),
        );
    }
}
