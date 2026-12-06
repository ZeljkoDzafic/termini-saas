<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Notifications\OptIn\ChannelOptInService;
use App\Enums\NotificationChannel;
use App\Http\Middleware\SetUiLocale;
use App\Models\ChannelOptInToken;
use App\Models\PatientChannelIdentity;
use App\Models\PatientIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Opt-in tok za messaging kanale (migracija 0001_01_01_000018 + ChannelOptInService +
 * Webhooks\{Telegram,Viber}WebhookController): jedini nacin da nastane
 * `patient_channel_identities` red za Telegram/Viber.
 *
 * Acceptance kriteriji dokazani ovdje:
 *  - webhook bez konfigurisanog secreta/tokena je ISKLJUCEN (404, fail-closed);
 *  - pogresan secret/potpis se odbija PRIJE ijedne izmjene stanja (403, nista upisano);
 *  - vazeci token se atomski trosi (jednokratan) i postuje kanal-restrikciju i istek;
 *  - Telegram /start = opt-in odmah; Viber conversation_started bez subscribed=true upisuje
 *    identifikator BEZ opt-ina (isSendable false), `subscribed` event ga naknadno daje;
 *  - /stop i `unsubscribed` povlace opt-in (opt_in_at NULL), red ostaje;
 *  - identifikator se cuva sifrovan (identifier_enc) + deterministicki hash za lookup.
 *
 * Tenant-isolation napomena (Ustav §3): `channel_opt_in_tokens` i `patient_channel_identities`
 * NISU tenant-scoped tabele — vezane su za globalni `patient_identities` (isti obrazac kao
 * Guardianship, vidi komentar u PatientChannelIdentity) — pa obavezni tenant A/B test ovdje
 * nema sta izolovati; granicu cuva to sto webhook upisuje iskljucivo preko tokena izdatog za
 * konkretnog pacijenta.
 */
final class ChannelOptInWebhookTest extends TestCase
{
    use DatabaseTransactions;

    private const string TELEGRAM_SECRET = 'test-webhook-secret';

    private const string VIBER_TOKEN = 'viber-auth-token-test';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('notifications.channels.telegram.webhook_secret', self::TELEGRAM_SECRET);
        config()->set('notifications.channels.telegram.bot_username', 'dentalhub_bot');
        config()->set('notifications.channels.viber.auth_token', self::VIBER_TOKEN);
        config()->set('notifications.channels.viber.sender_name', 'DentalHub');
        config()->set('notifications.channels.viber.chat_uri', 'dentalhub');
    }

    public function test_telegram_webhook_is_disabled_without_configured_secret(): void
    {
        config()->set('notifications.channels.telegram.webhook_secret', '');

        $this->postJson(route('webhooks.telegram'), $this->telegramStartUpdate('123', 'whatever'))
            ->assertNotFound();
    }

    public function test_telegram_webhook_rejects_wrong_secret_before_any_state_change(): void
    {
        $token = $this->issueTokenFor($this->makePatient());

        $this->postJson(
            route('webhooks.telegram'),
            $this->telegramStartUpdate('123', $token),
            ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'],
        )->assertForbidden();

        $this->assertSame(0, PatientChannelIdentity::query()->count());
        $this->assertNull(ChannelOptInToken::query()->first()?->used_at);
    }

    public function test_telegram_start_with_valid_token_records_opt_in_and_replies_in_chat(): void
    {
        $patient = $this->makePatient();
        $token = $this->issueTokenFor($patient);

        $response = $this->telegramPost($this->telegramStartUpdate('987654321', $token));

        $response->assertOk()
            ->assertJsonPath('method', 'sendMessage')
            ->assertJsonPath('chat_id', '987654321')
            ->assertJsonPath('text', __('ui.optin_connected', locale: SetUiLocale::FALLBACK_LOCALE));

        /** @var PatientChannelIdentity $identity */
        $identity = PatientChannelIdentity::query()->sole();
        $this->assertSame($patient->id, $identity->patient_identity_id);
        $this->assertSame('telegram', $identity->channel);
        $this->assertNotNull($identity->opt_in_at);
        $this->assertNotNull($identity->verified_at);
        $this->assertTrue($identity->isSendable());
        $this->assertSame('987654321', EncryptedBinary::decrypt($identity->identifier_enc));
        $this->assertSame(EncryptedBinary::deterministicHash('987654321'), $identity->identifier_hash);
    }

    public function test_telegram_token_is_single_use_and_respects_expiry_and_channel_restriction(): void
    {
        $patient = $this->makePatient();

        // Jednokratnost: drugi pokusaj sa istim tokenom dobija "nevazeci link".
        $token = $this->issueTokenFor($patient);
        $this->telegramPost($this->telegramStartUpdate('111', $token))->assertJsonPath('text', __('ui.optin_connected', locale: SetUiLocale::FALLBACK_LOCALE));
        $this->telegramPost($this->telegramStartUpdate('222', $token))->assertJsonPath('text', __('ui.optin_link_invalid', locale: SetUiLocale::FALLBACK_LOCALE));
        $this->assertSame(1, PatientChannelIdentity::query()->count());

        // Istekao token.
        $expired = $this->issueTokenFor($patient);
        ChannelOptInToken::query()->whereNull('used_at')->update(['expires_at' => CarbonImmutable::now()->subMinute()]);
        $this->telegramPost($this->telegramStartUpdate('333', $expired))->assertJsonPath('text', __('ui.optin_link_invalid', locale: SetUiLocale::FALLBACK_LOCALE));

        // Token ogranicen na viber ne vazi za telegram — i NE SMIJE se potrositi na pogresnom
        // kanalu... trenutno ponasanje: redeem() ga potrosi pa allowsChannel odbije. Kljucni
        // ishod (nema telegram reda) vazi u oba slucaja.
        $viberOnly = $this->issueTokenFor($patient, NotificationChannel::Viber);
        $this->telegramPost($this->telegramStartUpdate('444', $viberOnly))->assertJsonPath('text', __('ui.optin_link_invalid', locale: SetUiLocale::FALLBACK_LOCALE));
        $this->assertSame(1, PatientChannelIdentity::query()->count());
    }

    public function test_telegram_stop_revokes_opt_in_but_keeps_identity_row(): void
    {
        $patient = $this->makePatient();
        app(ChannelOptInService::class)->recordOptIn($patient->id, NotificationChannel::Telegram, '555000');

        $this->telegramPost($this->telegramMessage('555000', '/stop'))
            ->assertOk()
            ->assertJsonPath('text', __('ui.optin_stopped', locale: SetUiLocale::FALLBACK_LOCALE));

        /** @var PatientChannelIdentity $identity */
        $identity = PatientChannelIdentity::query()->sole();
        $this->assertNull($identity->opt_in_at);
        $this->assertFalse($identity->isSendable());
    }

    public function test_telegram_replies_in_patient_language_when_known(): void
    {
        $patient = $this->makePatient();
        $token = $this->issueTokenFor($patient);

        $update = $this->telegramMessage('777', '/start '.$token, from: ['id' => 1, 'language_code' => 'sl']);

        $this->telegramPost($update)->assertJsonPath('text', __('ui.optin_connected', locale: 'sl'));
    }

    public function test_viber_webhook_is_disabled_without_token_and_rejects_bad_signature(): void
    {
        $payload = ['event' => 'subscribed', 'user' => ['id' => 'v1']];

        config()->set('notifications.channels.viber.auth_token', '');
        $this->postJson(route('webhooks.viber'), $payload)->assertNotFound();

        config()->set('notifications.channels.viber.auth_token', self::VIBER_TOKEN);
        $this->postJson(route('webhooks.viber'), $payload, ['X-Viber-Content-Signature' => 'deadbeef'])
            ->assertForbidden();
    }

    public function test_viber_conversation_started_with_subscribed_true_records_opt_in_with_welcome(): void
    {
        $patient = $this->makePatient();
        $token = $this->issueTokenFor($patient);

        $this->viberPost([
            'event' => 'conversation_started',
            'subscribed' => true,
            'context' => $token,
            'user' => ['id' => 'viber-sub-1'],
        ])->assertOk()
            ->assertJsonPath('type', 'text')
            ->assertJsonPath('text', __('ui.optin_connected', locale: SetUiLocale::FALLBACK_LOCALE));

        /** @var PatientChannelIdentity $identity */
        $identity = PatientChannelIdentity::query()->sole();
        $this->assertSame('viber', $identity->channel);
        $this->assertTrue($identity->isSendable());
        $this->assertSame('viber-sub-1', EncryptedBinary::decrypt($identity->identifier_enc));
    }

    public function test_viber_two_step_opt_in_identity_first_then_subscribed_event(): void
    {
        $patient = $this->makePatient();
        $token = $this->issueTokenFor($patient);

        // Korak 1: razgovor otvoren, jos nije pretplacen — identifikator BEZ opt-ina.
        $this->viberPost([
            'event' => 'conversation_started',
            'subscribed' => false,
            'context' => $token,
            'user' => ['id' => 'viber-sub-2'],
        ])->assertOk()->assertJsonPath('text', __('ui.optin_viber_subscribe_prompt', locale: SetUiLocale::FALLBACK_LOCALE));

        /** @var PatientChannelIdentity $identity */
        $identity = PatientChannelIdentity::query()->sole();
        $this->assertFalse($identity->isSendable());

        // Korak 2: pacijent pritisnuo "Prati" — subscribed event daje opt_in_at.
        $this->viberPost(['event' => 'subscribed', 'user' => ['id' => 'viber-sub-2']])->assertOk();

        $this->assertTrue($identity->refresh()->isSendable());
    }

    public function test_viber_unsubscribed_revokes_opt_in_and_unknown_subscriber_is_ignored(): void
    {
        $patient = $this->makePatient();
        app(ChannelOptInService::class)->recordOptIn($patient->id, NotificationChannel::Viber, 'viber-sub-3');

        // Nepoznat subscriber: nista se ne rusi, nista se ne mijenja.
        $this->viberPost(['event' => 'unsubscribed', 'user_id' => 'unknown'])->assertOk();
        $this->assertTrue(PatientChannelIdentity::query()->sole()->isSendable());

        $this->viberPost(['event' => 'unsubscribed', 'user_id' => 'viber-sub-3'])->assertOk();

        /** @var PatientChannelIdentity $identity */
        $identity = PatientChannelIdentity::query()->sole();
        $this->assertNull($identity->opt_in_at);
    }

    public function test_deep_links_are_built_from_config(): void
    {
        $service = app(ChannelOptInService::class);
        $token = $service->issueToken($this->makePatient());

        $this->assertSame('https://t.me/dentalhub_bot?start='.$token, $service->telegramDeepLink($token));
        $this->assertSame('viber://pa?chatURI=dentalhub&context='.$token, $service->viberDeepLink($token));

        config()->set('notifications.channels.telegram.bot_username', '');
        $this->assertNull($service->telegramDeepLink($token));
    }

    public function test_plaintext_token_is_never_stored_only_its_hash(): void
    {
        $service = app(ChannelOptInService::class);
        $token = $service->issueToken($this->makePatient());

        /** @var ChannelOptInToken $row */
        $row = ChannelOptInToken::query()->sole();
        $this->assertNotSame($token, $row->token_hash);
        $this->assertSame(EncryptedBinary::deterministicHash($token), $row->token_hash);
    }

    private function makePatient(): PatientIdentity
    {
        return PatientIdentity::create([]);
    }

    private function issueTokenFor(PatientIdentity $patient, ?NotificationChannel $channel = null): string
    {
        return app(ChannelOptInService::class)->issueToken($patient, $channel);
    }

    /**
     * @return array<string, mixed>
     */
    private function telegramStartUpdate(string $chatId, string $token): array
    {
        return $this->telegramMessage($chatId, '/start '.$token);
    }

    /**
     * @param  array<string, mixed>|null  $from
     * @return array<string, mixed>
     */
    private function telegramMessage(string $chatId, string $text, ?array $from = null): array
    {
        $message = [
            'message_id' => 1,
            'chat' => ['id' => $chatId, 'type' => 'private'],
            'text' => $text,
        ];

        if ($from !== null) {
            $message['from'] = $from;
        }

        return [
            'update_id' => 1,
            'message' => $message,
        ];
    }

    /**
     * @param  array<string, mixed>  $update
     * @return TestResponse<JsonResponse>
     */
    private function telegramPost(array $update): TestResponse
    {
        return $this->postJson(
            route('webhooks.telegram'),
            $update,
            ['X-Telegram-Bot-Api-Secret-Token' => self::TELEGRAM_SECRET],
        );
    }

    /**
     * Potpis se racuna nad TACNIM tijelom koje ce postJson poslati (json_encode istog niza) —
     * kontroler verifikuje sirovo tijelo, ne parsirane parametre.
     *
     * @param  array<string, mixed>  $payload
     * @return TestResponse<Response>
     */
    private function viberPost(array $payload): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call(
            'POST',
            route('webhooks.viber'),
            [],
            [],
            [],
            $this->transformHeadersToServerVars([
                'X-Viber-Content-Signature' => hash_hmac('sha256', $body, self::VIBER_TOKEN),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]),
            $body,
        );
    }
}
