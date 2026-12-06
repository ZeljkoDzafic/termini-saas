<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Notifications\CascadingReminderChannel;
use App\Domain\Notifications\ChannelCascade;
use App\Domain\Notifications\Exceptions\AllChannelsFailedException;
use App\Domain\Notifications\MessagingChannelRegistry;
use App\Domain\Notifications\OutboundMessage;
use App\Domain\Notifications\PatientChannelIdentityDirectory;
use App\Domain\Notifications\ReminderMessageComposer;
use App\Domain\Scheduling\AppointmentReminderService;
use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\PatientChannelIdentity;
use App\Models\PatientIdentity;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Ponasanje kaskade (App\Domain\Notifications\ChannelCascade) i njenog spoja sa podsjetnicima
 * (CascadingReminderChannel -> AppointmentReminderService). Produktna odluka 2026-08-03: OTT kanali
 * su primarni, SMS je fallback — redoslijed `telegram, viber, whatsapp, sms`.
 *
 * Sedam pravila koja se ovdje dokazuju:
 *  1. prvi uspjeh zaustavlja kaskadu i sljedeci kanal se NE zove (assertNotSent),
 *  2. pad prvog kanala vodi na drugi,
 *  3. kanal za koji pacijent nema identifikator se preskace BEZ HTTP poziva,
 *  4. OTT kanal bez `opt_in_at` se preskace kao nedostupan (GDPR + ToS platformi),
 *  5. svi kanali padnu => domenski izuzetak, nikad tih no-op,
 *  6. notification_log nosi kanal koji je STVARNO uspio (ne prvi probani), i nijedno polje ne nosi
 *     tekst poruke ni broj telefona (AGENTS.md pravilo 7, T1204),
 *  7. bez konfiguracije nema NIJEDNOG HTTP poziva.
 *
 * `Http::preventStrayRequests()` je ukljucen u setUp za sve testove — poziv na neregistrovan URL
 * puca umjesto da izadje na internet.
 */
final class ChannelCascadeTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private const string PHONE = '+387 61 111 222';

    private const string TELEGRAM_CHAT_ID = '987654321';

    private const string VIBER_SUBSCRIBER_ID = 'viber-subscriber-xyz';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_first_success_stops_the_cascade_and_next_channels_are_never_called(): void
    {
        $this->enableAllChannels();
        $patient = $this->makePatient();
        $this->addChannelIdentity($patient, 'telegram', self::TELEGRAM_CHAT_ID);
        $this->addChannelIdentity($patient, 'viber', self::VIBER_SUBSCRIBER_ID);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1001]]),
            'chatapi.viber.com/*' => Http::response(['status' => 0, 'message_token' => 'vt-1']),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]]),
            'test123.api.infobip.com/*' => Http::response(['messages' => [['messageId' => 'sms-1', 'status' => ['groupId' => 1]]]]),
        ]);

        $result = $this->cascade()->dispatch($patient, $this->message());

        $this->assertSame(NotificationChannel::Telegram, $result->channel);
        $this->assertSame('1001', $result->reference->providerMessageId);
        $this->assertSame([], $result->failedChannels());

        Http::assertSentCount(1);
        $this->assertNoRequestTo('chatapi.viber.com');
        $this->assertNoRequestTo('graph.facebook.com');
        $this->assertNoRequestTo('api.infobip.com');
    }

    public function test_failure_of_first_channel_falls_through_to_the_next(): void
    {
        $this->enableAllChannels();
        $patient = $this->makePatient();
        $this->addChannelIdentity($patient, 'telegram', self::TELEGRAM_CHAT_ID);
        $this->addChannelIdentity($patient, 'viber', self::VIBER_SUBSCRIBER_ID);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 403], 403),
            'chatapi.viber.com/*' => Http::response(['status' => 0, 'message_token' => 'vt-2']),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]]),
            'test123.api.infobip.com/*' => Http::response(['messages' => [['messageId' => 'sms-2', 'status' => ['groupId' => 1]]]]),
        ]);

        $result = $this->cascade()->dispatch($patient, $this->message());

        $this->assertSame(NotificationChannel::Viber, $result->channel);
        $this->assertSame('vt-2', $result->reference->providerMessageId);
        $this->assertSame(['telegram'], $result->failedChannels());

        Http::assertSentCount(2);
        // Kaskada je stala na Viberu — WhatsApp i SMS se nisu zvali.
        $this->assertNoRequestTo('graph.facebook.com');
        $this->assertNoRequestTo('api.infobip.com');
    }

    /**
     * Telegram je ukljucen i konfigurisan, ali pacijent nema `chat_id` (nikad nije poslao `/start`).
     * Takav kanal se preskace BEZ ijednog HTTP poziva — ne "probaj pa vidi".
     */
    public function test_channel_the_patient_does_not_have_is_skipped_without_any_http_call(): void
    {
        $this->enableAllChannels();
        // Samo telefon iz contact_enc — nijedan red u patient_channel_identities.
        $patient = $this->makePatient();

        Http::fake([
            'test123.api.infobip.com/*' => Http::response(['messages' => [['messageId' => 'sms-3', 'status' => ['groupId' => 1]]]]),
        ]);

        $result = $this->cascade()->dispatch($patient, $this->message());

        $this->assertSame(NotificationChannel::Sms, $result->channel);
        $this->assertSame([], $result->failedChannels(), 'Nedostupan kanal nije "pao" — preskocen je bez pokusaja.');

        Http::assertSentCount(1);
        $this->assertNoRequestTo('api.telegram.org');
        $this->assertNoRequestTo('chatapi.viber.com');
        $this->assertNoRequestTo('graph.facebook.com');
    }

    /**
     * OPT-IN NIJE DEKORACIJA: identifikator postoji, ali bez `opt_in_at` slanje na OTT kanal nema
     * pravnu osnovu (GDPR) i krsi ToS platforme (Meta gasi WABA racune zbog toga). Kanal se tretira
     * kao NEDOSTUPAN.
     */
    public function test_ott_channel_without_opt_in_is_skipped_as_unavailable(): void
    {
        $this->enableAllChannels();
        $patient = $this->makePatient();
        $this->addChannelIdentity($patient, 'telegram', self::TELEGRAM_CHAT_ID, optIn: false);
        $this->addChannelIdentity($patient, 'whatsapp', '38761111222', optIn: false);

        Http::fake([
            'test123.api.infobip.com/*' => Http::response(['messages' => [['messageId' => 'sms-4', 'status' => ['groupId' => 1]]]]),
        ]);

        $result = $this->cascade()->dispatch($patient, $this->message());

        $this->assertSame(NotificationChannel::Sms, $result->channel);

        Http::assertSentCount(1);
        $this->assertNoRequestTo('api.telegram.org');
        $this->assertNoRequestTo('graph.facebook.com');
    }

    public function test_opt_in_makes_the_same_channel_available_again(): void
    {
        $this->enableAllChannels();
        $patient = $this->makePatient();
        $identity = $this->addChannelIdentity($patient, 'telegram', self::TELEGRAM_CHAT_ID, optIn: false);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 2002]]),
            'test123.api.infobip.com/*' => Http::response(['messages' => [['messageId' => 'sms-5', 'status' => ['groupId' => 1]]]]),
        ]);

        $identity->opt_in_at = CarbonImmutable::now()->subMinute();
        $identity->save();

        $result = $this->cascade()->dispatch($patient, $this->message());

        $this->assertSame(NotificationChannel::Telegram, $result->channel);
        $this->assertNoRequestTo('api.infobip.com');
    }

    public function test_when_every_channel_fails_the_cascade_throws_a_domain_exception(): void
    {
        $this->enableAllChannels();
        $patient = $this->makePatient();
        $this->addChannelIdentity($patient, 'telegram', self::TELEGRAM_CHAT_ID);
        $this->addChannelIdentity($patient, 'viber', self::VIBER_SUBSCRIBER_ID);
        $this->addChannelIdentity($patient, 'whatsapp', '38761111222');

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false], 500),
            'chatapi.viber.com/*' => Http::response(['status' => 3], 500),
            'graph.facebook.com/*' => Http::response(['error' => ['code' => 131026]], 400),
            'test123.api.infobip.com/*' => Http::response(['requestError' => []], 503),
        ]);

        try {
            $this->cascade()->dispatch($patient, $this->message());
            $this->fail('Kaskada bez ijednog uspjeha mora baciti AllChannelsFailedException, ne tiho stati.');
        } catch (AllChannelsFailedException $failure) {
            $message = $failure->getMessage();

            foreach (['telegram', 'viber', 'whatsapp', 'sms'] as $channelKey) {
                $this->assertStringContainsString($channelKey, $message);
            }

            // Ni izuzetak koji sazima cijelu kaskadu ne smije nositi primaoca ni tekst poruke.
            $this->assertStringNotContainsString(self::TELEGRAM_CHAT_ID, $message);
            $this->assertStringNotContainsString('61111222', $message);
            $this->assertStringNotContainsString('termin', $message);
        }

        Http::assertSentCount(4);
    }

    /**
     * Bez ijedne env varijable (default config: svi kanali `enabled=false`) kaskada ne smije
     * napraviti nijedan mrezni poziv — CI i lokalno okruzenje ne salju nista vani.
     */
    public function test_without_configuration_no_channel_makes_an_http_call(): void
    {
        // Catch-all fake: da bi svaki (nezeljeni) poziv bio ZABILJEZEN i oborio assertNothingSent,
        // umjesto da pukne kao stray i bude progutan kao "neuspjeh kanala".
        Http::fake();

        $patient = $this->makePatient();
        $this->addChannelIdentity($patient, 'telegram', self::TELEGRAM_CHAT_ID);

        $this->expectException(AllChannelsFailedException::class);

        try {
            $this->cascade()->dispatch($patient, $this->message());
        } finally {
            Http::assertNothingSent();
        }
    }

    /**
     * T1204 + zahtjev kaskade: zatrazen je `sms`, isporuceno Viberom (Telegram pao) — u
     * notification_log mora stajati `viber`, kanal koji je STVARNO isporucio poruku. Uz to: nijedno
     * polje reda ne smije sadrzavati tekst poruke ni broj telefona pacijenta.
     */
    public function test_notification_log_carries_the_channel_that_actually_delivered(): void
    {
        $this->enableAllChannels();

        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = $this->makePatient();
        $this->addChannelIdentity($patient, 'telegram', self::TELEGRAM_CHAT_ID);
        $this->addChannelIdentity($patient, 'viber', self::VIBER_SUBSCRIBER_ID);
        $this->makeConfirmedAppointment($organization, $patient);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 403], 403),
            'chatapi.viber.com/*' => Http::response(['status' => 0, 'message_token' => 'vt-delivered']),
        ]);

        $written = $this->reminderService()->sendDueReminders();

        $channels = [];

        foreach ($written as $log) {
            $channels[] = $log->channel->value;
        }

        $this->assertContains('viber', $channels, 'Uspio je Viber (Telegram pao) — notification_log mora nositi viber.');
        $this->assertNotContains('telegram', $channels, 'Kanal koji je PAO se ne upisuje kao isporucen.');
        $this->assertNotContains('sms', $channels, 'sms je bio samo zahtjev/ulazna tacka kaskade, nije isporucio poruku.');

        $viberLog = NotificationLog::query()
            ->where('patient_identity_id', $patient->id)
            ->where('channel', NotificationChannel::Viber->value)
            ->firstOrFail();

        $this->assertSame('sent', $viberLog->status);
        $this->assertSame('vt-delivered', $viberLog->provider_message_id);
        $this->assertSame($organization->id, $viberLog->organization_id);
        $this->assertNull($viberLog->error);

        // AGENTS.md pravilo 7: ni tekst poruke, ni broj telefona, ni chat_id/subscriber ID.
        $forbidden = ['Podsjetnik', 'termin', 'otkazite', self::PHONE, '61111222', self::TELEGRAM_CHAT_ID, self::VIBER_SUBSCRIBER_ID];

        foreach (NotificationLog::query()->where('patient_identity_id', $patient->id)->get() as $log) {
            foreach ($log->getAttributes() as $column => $value) {
                if (! is_string($value)) {
                    continue;
                }

                foreach ($forbidden as $fragment) {
                    $this->assertStringNotContainsStringIgnoringCase(
                        $fragment,
                        $value,
                        sprintf('Kolona "%s" notification_log reda ne smije sadrzavati "%s".', $column, $fragment),
                    );
                }
            }
        }
    }

    /**
     * Regresija za deduplikaciju: red iz prvog pokretanja nosi `viber` (isporuceni kanal), a
     * sljedece pokretanje trazi `sms` — bez deduplikacije po cijelom redoslijedu kaskade
     * (AppointmentReminderService::deduplicationChannels) pacijent bi dobio DRUGU poruku.
     */
    public function test_second_run_does_not_send_again_through_the_cascade(): void
    {
        $this->enableAllChannels();

        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = $this->makePatient();
        $this->addChannelIdentity($patient, 'viber', self::VIBER_SUBSCRIBER_ID);
        $this->makeConfirmedAppointment($organization, $patient);

        Http::fake([
            'chatapi.viber.com/*' => Http::response(['status' => 0, 'message_token' => 'vt-once']),
        ]);

        $this->reminderService()->sendDueReminders();
        $this->reminderService()->sendDueReminders();

        Http::assertSentCount(1);

        $this->assertSame(
            1,
            NotificationLog::query()
                ->where('patient_identity_id', $patient->id)
                ->where('channel', NotificationChannel::Viber->value)
                ->count(),
        );
    }

    /**
     * Kaskada JEDINA u ovom lancu pise u aplikacioni log (evidencija neuspjeha kanala), pa mora
     * proci istu provjeru kao Tests\Feature\Production\LogRedactionTest: ni primalac (chat_id,
     * telefon), ni tekst poruke, ni tijelo odgovora provajdera ne smiju u log — a provajderi
     * primaoca vracaju upravo u tijelu greske (AGENTS.md pravilo 7).
     */
    public function test_application_log_never_receives_recipient_or_message_text(): void
    {
        $this->enableAllChannels();
        $patient = $this->makePatient();
        $this->addChannelIdentity($patient, 'telegram', self::TELEGRAM_CHAT_ID);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'chat not found: '.self::TELEGRAM_CHAT_ID], 400),
            'test123.api.infobip.com/*' => Http::response(['requestError' => ['text' => 'invalid destination 38761111222']], 503),
        ]);

        $logPath = storage_path('logs/laravel.log');
        $sizeBefore = is_file($logPath) ? filesize($logPath) : 0;

        try {
            $this->cascade()->dispatch($patient, $this->message());
            $this->fail('Kaskada je morala baciti AllChannelsFailedException.');
        } catch (AllChannelsFailedException) {
            // ocekivano — ovdje se testira SADRZAJ loga, ne izuzetak
        }

        $written = $this->newlyWrittenLogContent($logPath, $sizeBefore === false ? 0 : $sizeBefore);

        foreach ([self::TELEGRAM_CHAT_ID, '61111222', 'chat not found', 'invalid destination', 'Podsjetnik', 'test-bot-token', 'test-infobip-key'] as $forbidden) {
            $this->assertStringNotContainsString(
                $forbidden,
                $written,
                sprintf('Zabranjen sadrzaj "%s" se pojavio u novo-upisanom dijelu aplikacionog loga.', $forbidden),
            );
        }
    }

    private function newlyWrittenLogContent(string $logPath, int $sizeBefore): string
    {
        if (! is_file($logPath)) {
            $this->addToAssertionCount(1);

            return '';
        }

        $handle = fopen($logPath, 'rb');
        $this->assertNotFalse($handle);
        fseek($handle, $sizeBefore);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content === false ? '' : $content;
    }

    private function cascade(): ChannelCascade
    {
        return new ChannelCascade(new PatientChannelIdentityDirectory, new MessagingChannelRegistry);
    }

    private function reminderService(): AppointmentReminderService
    {
        return new AppointmentReminderService(new CascadingReminderChannel(
            $this->cascade(),
            new ReminderMessageComposer,
        ));
    }

    private function message(): OutboundMessage
    {
        return new OutboundMessage(
            templateKey: 'appointment_reminder_24h',
            text: 'Podsjetnik: imate stomatoloski termin 05.08.2026. u 09:30.',
            parameters: ['05.08.2026. u 09:30'],
        );
    }

    /**
     * Sve cetiri kanala ukljucena i "konfigurisana" izmisljenim kredencijalima — bez ovoga bi
     * kaskada preskocila svaki kanal (default config je namjerno sve-iskljuceno).
     */
    private function enableAllChannels(): void
    {
        config([
            'notifications.cascade.order' => ['telegram', 'viber', 'whatsapp', 'sms'],
            'notifications.cascade.trigger_channels' => ['sms'],
            'notifications.defaults.retry_attempts' => 1,
            'notifications.defaults.retry_delay_ms' => 0,
            'notifications.channels.telegram.enabled' => true,
            'notifications.channels.telegram.bot_token' => 'test-bot-token',
            'notifications.channels.viber.enabled' => true,
            'notifications.channels.viber.auth_token' => 'test-viber-token',
            'notifications.channels.viber.sender_name' => 'DentalHub Test',
            'notifications.channels.whatsapp.enabled' => true,
            'notifications.channels.whatsapp.access_token' => 'test-meta-token',
            'notifications.channels.whatsapp.phone_number_id' => '109876543210',
            'notifications.channels.sms.enabled' => true,
            'notifications.channels.sms.driver' => 'infobip',
            'notifications.channels.sms.api_key' => 'test-infobip-key',
            'notifications.channels.sms.base_url' => 'https://test123.api.infobip.com',
            'notifications.channels.sms.sender_id' => 'DentalHub',
        ]);
    }

    private function makePatient(): PatientIdentity
    {
        return PatientIdentity::create(['contact_enc' => EncryptedBinary::encrypt(self::PHONE)]);
    }

    private function addChannelIdentity(
        PatientIdentity $patient,
        string $channel,
        string $identifier,
        bool $optIn = true,
    ): PatientChannelIdentity {
        return PatientChannelIdentity::create([
            'patient_identity_id' => $patient->id,
            'channel' => $channel,
            'identifier_enc' => EncryptedBinary::encrypt($identifier),
            'opt_in_at' => $optIn ? CarbonImmutable::now()->subDay() : null,
        ]);
    }

    private function makeConfirmedAppointment(Organization $organization, PatientIdentity $patient): Appointment
    {
        $location = $this->makeLocation($organization);
        $start = CarbonImmutable::now()->addHours(2);

        return Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'patient_identity_id' => $patient->id,
            'slot' => new TimeRange($start, $start->addMinutes(30)),
            'status' => AppointmentStatus::Confirmed,
        ]);
    }

    private function assertNoRequestTo(string $host): void
    {
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), $host));
    }
}
