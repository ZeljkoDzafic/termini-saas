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
 * Telegram Bot API: `POST https://api.telegram.org/bot{token}/sendMessage` sa tijelom
 * `{chat_id, text, parse_mode}`.
 *
 * Zasto je prvi u kaskadi: Bot API je BESPLATAN i ne trazi nikakvo odobrenje platforme, dovoljna je
 * registracija bota kod @BotFather. Nema cijene po poruci (za razliku od SMS-a i WhatsApp-a) i nema
 * partnerskog/business odobrenja (za razliku od Vibera i WhatsApp-a).
 *
 * OGRANICENJE KOJE ODREDJUJE CIJELI DIZAJN (nije bug, nego kako Telegram radi): bot NE MOZE
 * inicirati razgovor. Pacijent mora PRVI poslati `/start` botu; tek tada Telegram u webhook update-u
 * posalje `chat_id` koji je jedini adresabilan identifikator. `chat_id` NIJE broj telefona i ne
 * moze se iz njega izvesti — cita se ISKLJUCIVO iz `patient_channel_identities`
 * (channel='telegram'), gdje ga upisuje webhook koji obradjuje `/start`.
 *
 * Ta prinuda je GDPR-POVOLJNA, ne prepreka: `/start` je dokaziv, korisnicki iniciran opt-in
 * (upisuje se u `patient_channel_identities.opt_in_at`), pa Telegram kanal po dizajnu ne moze
 * poslati poruku pacijentu koji to nije zatrazio. Kod SMS-a taj dokaz mora nastati odvojeno.
 *
 * `parse_mode` je konfigurabilan (HTML/MarkdownV2). Ako se ikad bude slao tekst sa korisnickim
 * sadrzajem, on MORA biti escapovan prije slanja — inace Telegram odbije poruku na neuparenom
 * tagu; podsjetnici koje sastavlja ReminderMessageComposer su fiksnog oblika, pa taj problem danas
 * ne postoji.
 */
final readonly class TelegramChannel implements MessagingChannel
{
    use GuardsHttpTransport;

    public const string CHANNEL_KEY = 'telegram';

    public function __construct(
        private string $botToken,
        private string $baseUrl = 'https://api.telegram.org',
        private string $parseMode = 'HTML',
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
        return NotificationChannel::Telegram;
    }

    public function isConfigured(): bool
    {
        return trim($this->botToken) !== '' && trim($this->baseUrl) !== '';
    }

    /**
     * @param  string  $recipient  Telegram `chat_id` (numericki string), NIKAD broj telefona
     */
    public function send(string $recipient, OutboundMessage $message): MessageDispatchReference
    {
        if (! $this->isConfigured()) {
            throw ChannelNotConfiguredException::forChannel(self::CHANNEL_KEY);
        }

        // Token je dio URL-a (tako je Bot API dizajniran) — zato se ni URL ni izuzetak sa URL-om
        // nikad ne loguju (AGENTS.md pravilo 7: token ne smije u log).
        $response = $this->guardTransport(self::CHANNEL_KEY, fn (): Response => Http::asJson()
            ->timeout($this->timeoutSeconds)
            ->retry($this->retryAttempts, $this->retryDelayMilliseconds, throw: false)
            ->post(sprintf('%s/bot%s/sendMessage', rtrim($this->baseUrl, '/'), $this->botToken), [
                'chat_id' => $recipient,
                'text' => $message->text,
                'parse_mode' => $this->parseMode,
            ]));

        if ($response->failed()) {
            throw ChannelDeliveryFailedException::forHttpStatus(self::CHANNEL_KEY, $response->status());
        }

        $payload = $response->json();

        // Bot API vraca HTTP 200 i za logicke greske, sa `ok: false` — status kod nije dovoljan.
        // Namjerno se odbija SAMO eksplicitan `ok: false`: odgovor bez polja `ok` (npr. proxy koji
        // prepakuje tijelo) se tretira kao prihvacen, jer je poruka vjerovatno poslata i ponovni
        // pokusaj kroz sljedeci kanal bi znacio duplu poruku pacijentu.
        if (ProviderResponse::boolAt($payload, ['ok']) === false) {
            throw ChannelDeliveryFailedException::forProviderRejection(
                self::CHANNEL_KEY,
                (string) (ProviderResponse::intAt($payload, ['error_code']) ?? 'not_ok'),
            );
        }

        // Prihvaceno bez message_id: poruka JE poslata, pa se ne smije tretirati kao neuspjeh
        // (kaskada bi otisla na sljedeci kanal i pacijent bi dobio duplu poruku).
        $messageId = ProviderResponse::stringAt($payload, ['result', 'message_id'])
            ?? self::CHANNEL_KEY.'-accepted';

        return new MessageDispatchReference(
            providerMessageId: $messageId,
            sentAt: CarbonImmutable::now(),
        );
    }
}
