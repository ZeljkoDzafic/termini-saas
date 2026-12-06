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
 * WhatsApp Cloud API (Meta Graph): `POST https://graph.facebook.com/v21.0/{phone_number_id}/messages`,
 * header `Authorization: Bearer {token}`, tijelo sa `type:'template'` i
 * `template:{name, language:{code}, components}`.
 *
 * DVA OGRANICENJA KOJA NISU TEHNICKA NEGO POLITIKA PLATFORME:
 *  1. SABLON MORA BITI UNAPRIJED ODOBREN OD META. Poruku koju MI iniciramo (podsjetnik na termin)
 *     nije moguce poslati kao slobodan tekst — samo kao `template` cije je ime, jezik i tekst Meta
 *     pregledala i odobrila. Odobrenje traje od par minuta do par dana i moze biti ODBIJENO; svaka
 *     izmjena teksta je NOVO odobrenje. Zato `text` iz OutboundMessage ovdje NIJE poslat — salju se
 *     samo pozicioni parametri ({{1}}, {{2}}...) koji se umetnu u odobreni sablon.
 *  2. SLOBODAN TEKST RADI SAMO UNUTAR 24h PROZORA ("customer service window") nakon zadnje poruke
 *     KORISNIKA. Podsjetnik 24h prije termina po pravilu pada VAN tog prozora, pa je sablonski
 *     oblik jedini ispravan — implementacija namjerno ne podrzava `type:'text'` da se ta greska ne
 *     moze napraviti konfiguracijom.
 *
 * Dodatno prije produkcije: verifikovan Meta Business racun, registrovan `phone_number_id` (broj
 * koji NE smije biti aktivan u obicnoj WhatsApp/Business aplikaciji), prihvacena WhatsApp Business
 * politika i naplata po konverzaciji. Meta je TRECI PROCESOR licnih podataka (broj telefona
 * pacijenta + cinjenica da ima termin) — DPIA § Records of Processing to mora nositi kao zaseban
 * subprocessor unos sa potpisanim DPA prije prve poruke.
 *
 * `access_token`: dugotrajni System User token, nikad korisnicki token (istice). U kodu ga nema —
 * dolazi iz env-a kroz config/notifications.php.
 */
final readonly class WhatsAppChannel implements MessagingChannel
{
    use GuardsHttpTransport;

    public const string CHANNEL_KEY = 'whatsapp';

    /**
     * @param  array<string, string>  $templateNames  mapa notification_log.template_key => ime
     *                                                odobrenog Meta sablona (fallback: isti kljuc)
     */
    public function __construct(
        private string $accessToken,
        private string $phoneNumberId,
        private string $baseUrl = 'https://graph.facebook.com',
        private string $graphVersion = 'v21.0',
        private string $templateLanguage = 'bs',
        private array $templateNames = [],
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
        return NotificationChannel::Whatsapp;
    }

    public function isConfigured(): bool
    {
        return trim($this->accessToken) !== ''
            && trim($this->phoneNumberId) !== ''
            && trim($this->baseUrl) !== ''
            && trim($this->graphVersion) !== '';
    }

    /**
     * @param  string  $recipient  broj primaoca u E.164 bez vodece nule i bez '+' ili sa njim (Meta
     *                             prihvata oba oblika); nikad se ne loguje
     */
    public function send(string $recipient, OutboundMessage $message): MessageDispatchReference
    {
        if (! $this->isConfigured()) {
            throw ChannelNotConfiguredException::forChannel(self::CHANNEL_KEY);
        }

        $response = $this->guardTransport(self::CHANNEL_KEY, fn (): Response => Http::withToken($this->accessToken)
            ->asJson()
            ->timeout($this->timeoutSeconds)
            ->retry($this->retryAttempts, $this->retryDelayMilliseconds, throw: false)
            ->post(sprintf(
                '%s/%s/%s/messages',
                rtrim($this->baseUrl, '/'),
                $this->graphVersion,
                $this->phoneNumberId,
            ), [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipient,
                'type' => 'template',
                'template' => [
                    'name' => $this->templateNames[$message->templateKey] ?? $message->templateKey,
                    'language' => ['code' => $this->templateLanguage],
                    'components' => $this->components($message),
                ],
            ]));

        if ($response->failed()) {
            throw ChannelDeliveryFailedException::forHttpStatus(self::CHANNEL_KEY, $response->status());
        }

        $payload = $response->json();

        // Graph API vraca `{messages:[{id:'wamid...'}]}`. Nedostatak `id`-a se NE tretira kao
        // neuspjeh (HTTP 2xx znaci prihvaceno) da pacijent ne dobije duplu poruku kroz sljedeci
        // kanal — ali se tada nema cime pratiti status kod Mete, sto je poznat kompromis.
        return new MessageDispatchReference(
            providerMessageId: ProviderResponse::stringAt($payload, ['messages', 0, 'id']) ?? self::CHANNEL_KEY.'-accepted',
            sentAt: CarbonImmutable::now(),
        );
    }

    /**
     * Pozicioni parametri odobrenog sablona kao `body` komponenta. Prazan parametarski niz znaci
     * sablon bez zamjena — tada se `components` NE salje (Meta odbija praznu komponentu).
     *
     * @return list<array{type: string, parameters: list<array{type: string, text: string}>}>
     */
    private function components(OutboundMessage $message): array
    {
        if ($message->parameters === []) {
            return [];
        }

        $parameters = [];

        foreach ($message->parameters as $parameter) {
            $parameters[] = ['type' => 'text', 'text' => $parameter];
        }

        return [[
            'type' => 'body',
            'parameters' => $parameters,
        ]];
    }
}
