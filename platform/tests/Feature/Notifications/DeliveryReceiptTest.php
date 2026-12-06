<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\NotificationChannel;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Izvjestaji o dostavi (Infobip DLR webhook + DeliveryReceiptRecorder).
 *
 * Zasto uopste: `status='sent'` znaci samo "provajder je primio zahtjev". SMS na ugasen telefon
 * ili broj koji vise ne postoji izgleda kao uspjeh, pa ordinacija misli da je pacijent
 * obavijesten a nije.
 *
 * Dokazuje se:
 *  - bez konfigurisane tajne endpoint je ISKLJUCEN (404), pogresna tajna 403 — fail-closed;
 *  - DELIVERED postavlja status i `delivered_at`; neuspjeh postavlja `undelivered` + sifru razloga;
 *  - PENDING ne dira red (poruka je jos u prolazu);
 *  - zakasnjeli izvjestaj NE prepisuje vec zabiljezen `failed`;
 *  - jedan poziv nosi vise izvjestaja i svi se obrade;
 *  - u `error` ide SAMO sifra provajdera, nikad opis koji zna sadrzavati broj telefona.
 */
final class DeliveryReceiptTest extends TestCase
{
    use DatabaseTransactions;

    private const string SECRET = 'test-callback-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('notifications.channels.sms.callback_secret', self::SECRET);
    }

    public function test_endpoint_is_disabled_without_secret_and_rejects_wrong_one(): void
    {
        $log = $this->makeSentLog();

        config()->set('notifications.channels.sms.callback_secret', '');
        $this->postJson(route('webhooks.infobip.delivery'), $this->payload($log->provider_message_id, 'DELIVERED'))
            ->assertNotFound();

        config()->set('notifications.channels.sms.callback_secret', self::SECRET);
        $this->postJson(
            route('webhooks.infobip.delivery'),
            $this->payload($log->provider_message_id, 'DELIVERED'),
            ['X-Callback-Secret' => 'pogresna'],
        )->assertForbidden();

        // Nista nije promijenjeno prije autentikacije.
        $this->assertSame('sent', $this->refresh($log)->status);
    }

    public function test_delivered_report_marks_row_delivered_with_timestamp(): void
    {
        $log = $this->makeSentLog();

        $this->report((string) $log->provider_message_id, 'DELIVERED')
            ->assertOk()
            ->assertJsonPath('accepted', 1);

        $updated = $this->refresh($log);
        $this->assertSame('delivered', $updated->status);
        $this->assertNotNull($updated->delivered_at);
    }

    public function test_failed_report_marks_undelivered_and_stores_only_reason_code(): void
    {
        $log = $this->makeSentLog();

        $this->postJson(
            route('webhooks.infobip.delivery'),
            [
                'results' => [[
                    'messageId' => $log->provider_message_id,
                    'status' => ['groupName' => 'UNDELIVERABLE', 'name' => 'UNDELIVERABLE_NOT_DELIVERED'],
                    // `description` NAMJERNO nosi broj telefona — dokaz da ga ne prepisujemo u bazu.
                    'error' => ['name' => 'EC_ABSENT_SUBSCRIBER', 'description' => 'Broj +38761111222 nije dostupan'],
                ]],
            ],
            ['X-Callback-Secret' => self::SECRET],
        )->assertOk();

        $updated = $this->refresh($log);
        $this->assertSame('undelivered', $updated->status);
        $this->assertSame('EC_ABSENT_SUBSCRIBER', $updated->error);
        $this->assertStringNotContainsString('38761111222', (string) $updated->error);
        $this->assertNull($updated->delivered_at);
    }

    public function test_pending_report_leaves_row_untouched(): void
    {
        $log = $this->makeSentLog();

        $this->report((string) $log->provider_message_id, 'PENDING')->assertOk()->assertJsonPath('accepted', 0);

        $updated = $this->refresh($log);
        $this->assertSame('sent', $updated->status);
        $this->assertNull($updated->delivered_at);
    }

    public function test_late_report_never_overwrites_a_recorded_failure(): void
    {
        $log = $this->makeSentLog();
        $this->updateLog($log, ['status' => 'failed', 'error' => 'ChannelDeliveryFailedException']);

        $this->report((string) $log->provider_message_id, 'DELIVERED')->assertOk()->assertJsonPath('accepted', 0);

        $updated = $this->refresh($log);
        $this->assertSame('failed', $updated->status, 'Zakasnjeli izvjestaj ne smije prepisati zabiljezen neuspjeh.');
        $this->assertNull($updated->delivered_at);
    }

    public function test_unknown_message_id_is_accepted_without_error(): void
    {
        // Infobip ponavlja isporuku dok ne dobije 2xx — nepoznat ID ne smije vracati gresku.
        $this->report('nepostojeci-id', 'DELIVERED')->assertOk()->assertJsonPath('accepted', 0);
    }

    public function test_single_call_processes_multiple_reports(): void
    {
        $first = $this->makeSentLog();
        $second = $this->makeSentLog();

        $this->postJson(
            route('webhooks.infobip.delivery'),
            [
                'results' => [
                    ['messageId' => $first->provider_message_id, 'status' => ['groupName' => 'DELIVERED']],
                    ['messageId' => $second->provider_message_id, 'status' => ['groupName' => 'EXPIRED']],
                ],
            ],
            ['X-Callback-Secret' => self::SECRET],
        )->assertOk()->assertJsonPath('accepted', 2);

        $this->assertSame('delivered', $this->refresh($first)->status);
        $this->assertSame('undelivered', $this->refresh($second)->status);
    }

    /**
     * Ime `post()` je zauzeto Laravelovim TestCase::post() — otud `report()`.
     *
     * @return TestResponse<JsonResponse>
     */
    private function report(string $messageId, string $group): TestResponse
    {
        return $this->postJson(
            route('webhooks.infobip.delivery'),
            $this->payload($messageId, $group),
            ['X-Callback-Secret' => self::SECRET],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?string $messageId, string $group): array
    {
        return ['results' => [['messageId' => $messageId, 'status' => ['groupName' => $group]]]];
    }

    private function makeSentLog(): NotificationLog
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija '.Str::random(6),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);

        return app(TenantContext::class)->runFor($organization->id, fn (): NotificationLog => NotificationLog::create([
            'organization_id' => $organization->id,
            'channel' => NotificationChannel::Sms,
            'template_key' => 'appointment_reminder_24h',
            'status' => 'sent',
            'provider_message_id' => 'msg-'.Str::random(12),
            'sent_at' => now(),
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function updateLog(NotificationLog $log, array $attributes): void
    {
        NotificationLog::withoutTenantScope()->whereKey($log->id)->update($attributes);
    }

    private function refresh(NotificationLog $log): NotificationLog
    {
        /** @var NotificationLog $fresh */
        $fresh = NotificationLog::withoutTenantScope()->whereKey($log->id)->sole();

        return $fresh;
    }
}
