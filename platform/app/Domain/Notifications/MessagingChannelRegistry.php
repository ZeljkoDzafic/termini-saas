<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Channels\NullMessagingChannel;
use App\Domain\Notifications\Channels\SmsChannel;
use App\Domain\Notifications\Channels\TelegramChannel;
use App\Domain\Notifications\Channels\ViberChannel;
use App\Domain\Notifications\Channels\WhatsAppChannel;
use App\Enums\NotificationChannel;

/**
 * Jedina tacka koja gradi konkretne MessagingChannel objekte iz config/notifications.php. Kanali su
 * cisti `final readonly` objekti sa eksplicitnim konstruktorskim argumentima (kredencijal, URL,
 * timeout, retry) — nikad ne citaju config sami, pa su trivijalno testabilni bez diranja globalnog
 * stanja.
 *
 * NAMJERNO BEZ KESIRANJA: config se cita pri svakom `all()` pozivu (par malih readonly objekata po
 * dispatch-u). Kesiranje bi znacilo da `config([...])` u testu ili `config:cache` u deployu ne
 * primijeni izmjenu na vec konstruisan registry.
 *
 * Sve kredencijale ovdje daje `NotificationConfig` iz `env()` kroz config/notifications.php — u
 * kodu nema ni jednog tokena (AGENTS.md/DPIA zahtjev).
 */
final readonly class MessagingChannelRegistry
{
    /**
     * @param  array<string, MessagingChannel>  $overrides  zamjena kanala po kljucu (test dvojnici
     *                                                      ili buduci drugi provajder za isti kanal)
     */
    public function __construct(private array $overrides = []) {}

    public function get(string $key): ?MessagingChannel
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @return array<string, MessagingChannel>
     */
    public function all(): array
    {
        return [
            ...[
                TelegramChannel::CHANNEL_KEY => $this->telegram(),
                ViberChannel::CHANNEL_KEY => $this->viber(),
                WhatsAppChannel::CHANNEL_KEY => $this->whatsapp(),
                SmsChannel::CHANNEL_KEY => $this->sms(),
            ],
            ...$this->overrides,
        ];
    }

    private function telegram(): MessagingChannel
    {
        $key = TelegramChannel::CHANNEL_KEY;

        return new TelegramChannel(
            botToken: NotificationConfig::string("notifications.channels.$key.bot_token"),
            baseUrl: NotificationConfig::string("notifications.channels.$key.base_url", 'https://api.telegram.org'),
            parseMode: NotificationConfig::string("notifications.channels.$key.parse_mode", 'HTML'),
            timeoutSeconds: $this->timeout($key),
            retryAttempts: $this->retryAttempts($key),
            retryDelayMilliseconds: $this->retryDelay($key),
        );
    }

    private function viber(): MessagingChannel
    {
        $key = ViberChannel::CHANNEL_KEY;

        return new ViberChannel(
            authToken: NotificationConfig::string("notifications.channels.$key.auth_token"),
            senderName: NotificationConfig::string("notifications.channels.$key.sender_name"),
            baseUrl: NotificationConfig::string("notifications.channels.$key.base_url", 'https://chatapi.viber.com'),
            timeoutSeconds: $this->timeout($key),
            retryAttempts: $this->retryAttempts($key),
            retryDelayMilliseconds: $this->retryDelay($key),
        );
    }

    private function whatsapp(): MessagingChannel
    {
        $key = WhatsAppChannel::CHANNEL_KEY;

        return new WhatsAppChannel(
            accessToken: NotificationConfig::string("notifications.channels.$key.access_token"),
            phoneNumberId: NotificationConfig::string("notifications.channels.$key.phone_number_id"),
            baseUrl: NotificationConfig::string("notifications.channels.$key.base_url", 'https://graph.facebook.com'),
            graphVersion: NotificationConfig::string("notifications.channels.$key.graph_version", 'v21.0'),
            templateLanguage: NotificationConfig::string("notifications.channels.$key.template_language", 'bs'),
            templateNames: NotificationConfig::stringMap("notifications.channels.$key.template_names"),
            timeoutSeconds: $this->timeout($key),
            retryAttempts: $this->retryAttempts($key),
            retryDelayMilliseconds: $this->retryDelay($key),
        );
    }

    /**
     * `driver='null'` daje NullMessagingChannel — lokalno/staging okruzenje bez ugovorenog SMS
     * provajdera dobija kaskadu koja se uredno zavrsi, bez ijednog mreznog poziva.
     */
    private function sms(): MessagingChannel
    {
        $key = SmsChannel::CHANNEL_KEY;

        if (NotificationConfig::string("notifications.channels.$key.driver", 'infobip') === 'null') {
            return new NullMessagingChannel(NotificationChannel::Sms);
        }

        return new SmsChannel(
            apiKey: NotificationConfig::string("notifications.channels.$key.api_key"),
            baseUrl: NotificationConfig::string("notifications.channels.$key.base_url"),
            senderId: NotificationConfig::string("notifications.channels.$key.sender_id"),
            timeoutSeconds: $this->timeout($key),
            retryAttempts: $this->retryAttempts($key),
            retryDelayMilliseconds: $this->retryDelay($key),
        );
    }

    private function timeout(string $channelKey): int
    {
        return NotificationConfig::int(
            "notifications.channels.$channelKey.timeout_seconds",
            NotificationConfig::int('notifications.defaults.timeout_seconds', 10),
        );
    }

    private function retryAttempts(string $channelKey): int
    {
        return max(1, NotificationConfig::int(
            "notifications.channels.$channelKey.retry_attempts",
            NotificationConfig::int('notifications.defaults.retry_attempts', 1),
        ));
    }

    private function retryDelay(string $channelKey): int
    {
        return max(0, NotificationConfig::int(
            "notifications.channels.$channelKey.retry_delay_ms",
            NotificationConfig::int('notifications.defaults.retry_delay_ms', 0),
        ));
    }
}
