<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\OptIn\ChannelOptInService;
use App\Domain\Notifications\OptIn\WhatsAppStopHandler;
use App\Enums\NotificationChannel;
use App\Models\MarketingConsent;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientChannelIdentity;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * X41: dolazni WhatsApp webhook (Meta). Odgovor "STOP" povlaci opt-in kanala i opoziva marketinske pristanke kod svih
 * biznisa klijenta; potpis (X-Hub-Signature-256) se provjerava prije izmjene stanja; bez podesenog secreta je 404.
 * Provjereno i pod PRODUKCIJSKOM DB ulogom (opoziv je u kontekstu biznisa).
 */
final class WhatsAppStopWebhookTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;
    use RestrictedDatabaseRole;

    private const string SECRET = 'wa-app-secret-test';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('notifications.channels.whatsapp.app_secret', self::SECRET);
        config()->set('notifications.channels.whatsapp.verify_token', 'wa-verify-test');
    }

    public function test_is_disabled_without_configuration_and_rejects_bad_signature(): void
    {
        config()->set('notifications.channels.whatsapp.app_secret', '');
        $this->postJson(route('webhooks.whatsapp'), [])->assertNotFound();

        config()->set('notifications.channels.whatsapp.app_secret', self::SECRET);
        $patient = $this->optedInPatient('+38761111222');
        $body = $this->payload('38761111222', 'STOP');

        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], $body)->assertForbidden();
        $this->assertNotNull(PatientChannelIdentity::query()->where('patient_identity_id', $patient->id)->value('opt_in_at'), 'nista nije promijenjeno');
    }

    public function test_verification_handshake(): void
    {
        $this->get(route('webhooks.whatsapp.verify', ['hub.mode' => 'subscribe', 'hub.verify_token' => 'wa-verify-test', 'hub.challenge' => '12345']))
            ->assertOk()->assertSee('12345');
        $this->get(route('webhooks.whatsapp.verify', ['hub.mode' => 'subscribe', 'hub.verify_token' => 'wrong', 'hub.challenge' => '12345']))
            ->assertForbidden();
    }

    public function test_stop_revokes_channel_opt_in_and_marketing_consents_for_all_businesses_only_for_that_number(): void
    {
        $this->prepareRestrictedRole();
        $patient = $this->optedInPatient('+38761111222');
        $bystander = $this->optedInPatient('+38762333444');
        $orgs = [$this->makeOrganization(), $this->makeOrganization()];

        foreach ($orgs as $organization) {
            foreach ([$patient, $bystander] as $p) {
                PracticeRelationship::create(['organization_id' => $organization->id, 'patient_identity_id' => $p->id, 'status' => 'active']);
                OrganizationPatientRecord::create(['organization_id' => $organization->id, 'patient_identity_id' => $p->id, 'status' => 'active', 'alerts_summary' => [], 'marketing_opt_in' => true]);
                MarketingConsent::create([
                    'organization_id' => $organization->id, 'patient_identity_id' => $p->id, 'purpose' => 'recall',
                    'source' => 'in_practice', 'notice_version' => 'x', 'granted_at' => now(),
                ]);
            }
        }

        $this->asRestricted();
        $this->sendSigned($this->payload('38761111222', ' Stop. '))->assertOk();
        // Ostale poruke (ne-STOP) ne diraju nista.
        $this->sendSigned($this->payload('38762333444', 'Hvala, vidimo se'))->assertOk();

        $this->asOwner();
        $this->assertNull(PatientChannelIdentity::query()->where('patient_identity_id', $patient->id)->value('opt_in_at'));
        $this->assertNotNull(PatientChannelIdentity::query()->where('patient_identity_id', $bystander->id)->value('opt_in_at'));
        $this->assertSame(0, DB::table('marketing_consents')->where('patient_identity_id', $patient->id)->whereNull('revoked_at')->count());
        $this->assertSame(2, DB::table('marketing_consents')->where('patient_identity_id', $patient->id)->whereNotNull('revoked_at')->count());
        $this->assertSame(2, DB::table('marketing_consents')->where('patient_identity_id', $bystander->id)->whereNull('revoked_at')->count());
        $this->assertFalse((bool) DB::table('organization_patient_records')->where('patient_identity_id', $patient->id)->value('marketing_opt_in'));
    }

    public function test_opt_in_token_message_creates_whatsapp_identity_and_link_is_built(): void
    {
        config()->set('notifications.channels.whatsapp.display_number', '+387 61 000 111');
        $patient = PatientIdentity::create([]);
        $token = app(ChannelOptInService::class)->issueToken($patient, NotificationChannel::Whatsapp);

        $this->assertSame('https://wa.me/38761000111?text='.$token, app(ChannelOptInService::class)->whatsappDeepLink($token));

        $this->sendSigned($this->payload('38762555666', 'Pozdrav '.$token))->assertOk();
        $identity = PatientChannelIdentity::query()->where('patient_identity_id', $patient->id)->where('channel', 'whatsapp')->sole();
        $this->assertNotNull($identity->opt_in_at);

        // Token je jednokratan: ponovna poruka sa drugog broja ne mijenja identitet.
        $this->sendSigned($this->payload('38769999999', $token))->assertOk();
        $this->assertSame(1, PatientChannelIdentity::query()->where('patient_identity_id', $patient->id)->count());
        // Token izdat za Telegram ne vazi za WhatsApp.
        $tg = app(ChannelOptInService::class)->issueToken(PatientIdentity::create([]), NotificationChannel::Telegram);
        $this->sendSigned($this->payload('38761234567', $tg))->assertOk();
        $this->assertSame(0, PatientChannelIdentity::query()->where('channel', 'whatsapp')->where('patient_identity_id', '<>', $patient->id)->count());
    }

    public function test_unknown_number_is_ignored_and_stop_words_are_recognised(): void
    {
        $this->sendSigned($this->payload('38760000000', 'STOP'))->assertOk();
        $this->assertTrue(WhatsAppStopHandler::isStopMessage('ODJAVA'));
        $this->assertFalse(WhatsAppStopHandler::isStopMessage('stop sending me ads please'));
    }

    private function optedInPatient(string $phone): PatientIdentity
    {
        $patient = PatientIdentity::create([]);
        app(ChannelOptInService::class)->recordOptIn($patient->id, NotificationChannel::Whatsapp, $phone);

        return $patient;
    }

    private function payload(string $from, string $text): string
    {
        return (string) json_encode(['entry' => [['changes' => [['value' => ['messages' => [['from' => $from, 'type' => 'text', 'text' => ['body' => $text]]]]]]]]]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function sendSigned(string $body): TestResponse
    {
        return $this->call('POST', route('webhooks.whatsapp'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
        ], $body);
    }
}
