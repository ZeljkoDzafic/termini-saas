<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\Channels\SmsChannel;
use App\Domain\Notifications\Channels\TelegramChannel;
use App\Domain\Notifications\Channels\ViberChannel;
use App\Domain\Notifications\Channels\WhatsAppChannel;
use App\Domain\Notifications\Exceptions\ChannelDeliveryFailedException;
use App\Domain\Notifications\Exceptions\ChannelNotConfiguredException;
use App\Domain\Notifications\MessagingChannel;
use App\Domain\Notifications\OutboundMessage;
use App\Enums\NotificationChannel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ugovor svakog pojedinacnog messaging kanala (App\Domain\Notifications\Channels): tacan URL, tacno
 * auth zaglavlje i tacno tijelo zahtjeva, plus dva sigurnosna pravila koja nisu stvar stila:
 *
 *  1. BEZ KONFIGURACIJE NEMA MREZNOG POZIVA. `Http::preventStrayRequests()` je ukljucen za SVE
 *     testove ovdje, pa bi svaki poziv van registrovanog fake-a pukao — a testovi nekonfigurisanog
 *     kanala dodatno tvrde `assertNothingSent()`.
 *  2. TEKST PORUKE I PRIMALAC NE IZLAZE IZ KANALA. Poruka izuzetka se provjerava da NE sadrzi ni
 *     broj telefona ni tekst poruke, cak i kad ih provajder vrati u tijelu greske (AGENTS.md
 *     pravilo 7 — notification_log.error nosi klasu izuzetka, ali poruka ide u aplikacioni log).
 *
 * Ovi testovi ne diraju bazu (nema DatabaseTransactions) — kanal ne zna nista o modelima.
 */
final class MessagingChannelTest extends TestCase
{
    private const string TEXT = 'Podsjetnik: imate stomatoloski termin 05.08.2026. u 09:30.';

    private const string PHONE = '+38761111222';

    protected function setUp(): void
    {
        parent::setUp();

        // Nijedan test u ovoj klasi ne smije izaci na internet — svaki nefake-ovan poziv puca.
        Http::preventStrayRequests();
    }

    public function test_telegram_posts_chat_id_text_and_parse_mode_to_bot_api(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 4711]]),
        ]);

        $reference = (new TelegramChannel(botToken: 'bot-token-123'))->send('987654321', $this->message());

        $this->assertSame('4711', $reference->providerMessageId);

        Http::assertSentCount(1);
        Http::assertSent(static function (Request $request): bool {
            $data = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://api.telegram.org/botbot-token-123/sendMessage'
                && ($data['chat_id'] ?? null) === '987654321'
                && ($data['text'] ?? null) === self::TEXT
                && ($data['parse_mode'] ?? null) === 'HTML';
        });
    }

    public function test_telegram_treats_ok_false_as_failure_even_on_http_200(): void
    {
        // Bot API vraca HTTP 200 i za logicke greske — status kod nije dovoljan.
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 403, 'description' => 'bot was blocked by the user']),
        ]);

        $this->expectException(ChannelDeliveryFailedException::class);

        (new TelegramChannel(botToken: 'bot-token-123'))->send('987654321', $this->message());
    }

    public function test_viber_posts_receiver_text_and_sender_with_auth_token_header(): void
    {
        Http::fake([
            'chatapi.viber.com/*' => Http::response(['status' => 0, 'status_message' => 'ok', 'message_token' => 5098345698345]),
        ]);

        $channel = new ViberChannel(authToken: 'viber-auth-token', senderName: 'DentalHub');
        $reference = $channel->send('viber-subscriber-id', $this->message());

        $this->assertSame('5098345698345', $reference->providerMessageId);

        Http::assertSentCount(1);
        Http::assertSent(static function (Request $request): bool {
            $data = $request->data();
            $sender = $data['sender'] ?? null;

            return $request->method() === 'POST'
                && $request->url() === 'https://chatapi.viber.com/pa/send_message'
                && $request->hasHeader('X-Viber-Auth-Token', 'viber-auth-token')
                && ($data['receiver'] ?? null) === 'viber-subscriber-id'
                && ($data['type'] ?? null) === 'text'
                && ($data['text'] ?? null) === self::TEXT
                && is_array($sender)
                && ($sender['name'] ?? null) === 'DentalHub';
        });
    }

    public function test_viber_non_zero_status_is_failure_even_on_http_200(): void
    {
        // 5 = receiver nije subscriber Public Account-a; HTTP status je 200.
        Http::fake([
            'chatapi.viber.com/*' => Http::response(['status' => 5, 'status_message' => 'notSubscribed']),
        ]);

        $this->expectException(ChannelDeliveryFailedException::class);

        (new ViberChannel(authToken: 'viber-auth-token', senderName: 'DentalHub'))
            ->send('viber-subscriber-id', $this->message());
    }

    public function test_whatsapp_posts_approved_template_with_bearer_token(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TEST123']]]),
        ]);

        $channel = new WhatsAppChannel(
            accessToken: 'meta-system-user-token',
            phoneNumberId: '109876543210',
            templateLanguage: 'bs',
            templateNames: ['appointment_reminder_24h' => 'dh_appointment_reminder'],
        );

        $reference = $channel->send(self::PHONE, $this->message());

        $this->assertSame('wamid.TEST123', $reference->providerMessageId);

        Http::assertSentCount(1);
        Http::assertSent(static function (Request $request): bool {
            $data = $request->data();
            $template = $data['template'] ?? null;

            if (! is_array($template)) {
                return false;
            }

            $language = $template['language'] ?? null;
            $components = $template['components'] ?? null;
            $firstComponent = is_array($components) ? ($components[0] ?? null) : null;
            $parameters = is_array($firstComponent) ? ($firstComponent['parameters'] ?? null) : null;
            $firstParameter = is_array($parameters) ? ($parameters[0] ?? null) : null;

            return $request->method() === 'POST'
                && $request->url() === 'https://graph.facebook.com/v21.0/109876543210/messages'
                && $request->hasHeader('Authorization', 'Bearer meta-system-user-token')
                && ($data['messaging_product'] ?? null) === 'whatsapp'
                && ($data['to'] ?? null) === self::PHONE
                // Sablonski oblik je OBAVEZAN za poruku koju mi iniciramo (van 24h prozora);
                // slobodan tekst ovdje bi Meta odbila.
                && ($data['type'] ?? null) === 'template'
                && ($template['name'] ?? null) === 'dh_appointment_reminder'
                && is_array($language)
                && ($language['code'] ?? null) === 'bs'
                && is_array($firstParameter)
                && ($firstParameter['type'] ?? null) === 'text'
                && ($firstParameter['text'] ?? null) === '05.08.2026. u 09:30';
        });
    }

    public function test_sms_posts_infobip_advanced_payload_with_app_authorization_scheme(): void
    {
        Http::fake([
            'test123.api.infobip.com/*' => Http::response([
                'messages' => [['messageId' => 'infobip-msg-1', 'status' => ['groupId' => 1, 'groupName' => 'PENDING']]],
            ]),
        ]);

        $channel = new SmsChannel(
            apiKey: 'infobip-api-key',
            baseUrl: 'https://test123.api.infobip.com',
            senderId: 'DentalHub',
        );

        $reference = $channel->send(self::PHONE, $this->message());

        $this->assertSame('infobip-msg-1', $reference->providerMessageId);

        Http::assertSentCount(1);
        Http::assertSent(static function (Request $request): bool {
            $data = $request->data();
            $messages = $data['messages'] ?? null;
            $first = is_array($messages) ? ($messages[0] ?? null) : null;

            if (! is_array($first)) {
                return false;
            }

            $destinations = $first['destinations'] ?? null;
            $firstDestination = is_array($destinations) ? ($destinations[0] ?? null) : null;

            return $request->method() === 'POST'
                && $request->url() === 'https://test123.api.infobip.com/sms/2/text/advanced'
                // Infobip shema je `App {api_key}`, NE `Bearer` — najcesca greska u integraciji.
                && $request->hasHeader('Authorization', 'App infobip-api-key')
                && ($first['from'] ?? null) === 'DentalHub'
                && ($first['text'] ?? null) === self::TEXT
                && is_array($firstDestination)
                && ($firstDestination['to'] ?? null) === self::PHONE;
        });
    }

    public function test_sms_rejected_group_id_is_failure_even_on_http_200(): void
    {
        Http::fake([
            'test123.api.infobip.com/*' => Http::response([
                'messages' => [['messageId' => 'infobip-msg-2', 'status' => ['groupId' => 5, 'groupName' => 'REJECTED']]],
            ]),
        ]);

        $this->expectException(ChannelDeliveryFailedException::class);

        (new SmsChannel(apiKey: 'k', baseUrl: 'https://test123.api.infobip.com', senderId: 'DentalHub'))
            ->send(self::PHONE, $this->message());
    }

    /**
     * Kljuc je IME test scenarija (PHPUnit ga ispisuje uz neuspjeh), pa provider vraca mapu sa
     * string kljucevima, ne listu — prethodni `list<...>` tip nije opisivao ovaj niz.
     *
     * @return array<string, array{0: MessagingChannel, 1: NotificationChannel}>
     */
    public static function unconfiguredChannelProvider(): array
    {
        return [
            'telegram bez tokena' => [new TelegramChannel(botToken: ''), NotificationChannel::Telegram],
            'viber bez auth tokena' => [new ViberChannel(authToken: '', senderName: 'DentalHub'), NotificationChannel::Viber],
            'viber bez imena posiljaoca' => [new ViberChannel(authToken: 'token', senderName: ''), NotificationChannel::Viber],
            'whatsapp bez tokena' => [new WhatsAppChannel(accessToken: '', phoneNumberId: '123'), NotificationChannel::Whatsapp],
            'whatsapp bez phone_number_id' => [new WhatsAppChannel(accessToken: 'token', phoneNumberId: ''), NotificationChannel::Whatsapp],
            'sms bez api kljuca' => [new SmsChannel(apiKey: '', baseUrl: 'https://x.api.infobip.com', senderId: 'DentalHub'), NotificationChannel::Sms],
            // base_url je specifican za Infobip racun i nema univerzalni default — bez njega kanal
            // ne smije ni pokusati.
            'sms bez base_url' => [new SmsChannel(apiKey: 'k', baseUrl: '', senderId: 'DentalHub'), NotificationChannel::Sms],
        ];
    }

    #[DataProvider('unconfiguredChannelProvider')]
    public function test_unconfigured_channel_never_makes_http_request(MessagingChannel $channel, NotificationChannel $expected): void
    {
        $this->assertFalse($channel->isConfigured());
        $this->assertSame($expected, $channel->notificationChannel());
        $this->assertSame($expected->value, $channel->key(), 'Kljuc kanala mora biti isti rjecnik kao NotificationChannel.');

        try {
            $channel->send(self::PHONE, $this->message());
            $this->fail('Nekonfigurisan kanal je morao baciti ChannelNotConfiguredException.');
        } catch (ChannelNotConfiguredException) {
            // ocekivano
        }

        Http::assertNothingSent();
    }

    /**
     * AGENTS.md pravilo 7: primalac i tekst poruke ne smiju procuriti u poruku izuzetka — a
     * messaging API-ji rutinski vracaju primaoca u tijelu greske.
     */
    public function test_failure_exception_message_contains_neither_recipient_nor_message_text(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response([
                'ok' => false,
                'error_code' => 400,
                'description' => 'chat not found for '.self::PHONE.' while sending: '.self::TEXT,
            ], 400),
        ]);

        try {
            (new TelegramChannel(botToken: 'bot-token-123'))->send(self::PHONE, $this->message());
            $this->fail('Neuspjeh kanala je morao baciti ChannelDeliveryFailedException.');
        } catch (ChannelDeliveryFailedException $failure) {
            $message = $failure->getMessage();

            $this->assertStringNotContainsString(self::PHONE, $message);
            $this->assertStringNotContainsString('61111222', $message);
            $this->assertStringNotContainsString(self::TEXT, $message);
            $this->assertStringNotContainsString('chat not found', $message);
            // Token je dio Telegram URL-a — ne smije zavrsiti u poruci izuzetka ni u logu.
            $this->assertStringNotContainsString('bot-token-123', $message);
            $this->assertStringContainsString('telegram', $message);
        }
    }

    private function message(): OutboundMessage
    {
        return new OutboundMessage(
            templateKey: 'appointment_reminder_24h',
            text: self::TEXT,
            parameters: ['05.08.2026. u 09:30'],
        );
    }
}
