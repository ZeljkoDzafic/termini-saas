<?php

declare(strict_types=1);

namespace Tests\Feature\Marketing;

use App\Domain\Notifications\Channels\WhatsAppChannel;
use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Domain\Notifications\Marketing\MarketingOptOutLink;
use App\Domain\Notifications\ReminderMessageComposer;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\RecallInviteService;
use App\Models\AccessAuditLog;
use App\Models\MarketingConsent;
use App\Models\NotificationLog;
use App\Models\OrganizationPatientRecord;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Marketinski pristanak (zasebna tabela, RLS, opoziv, audit, verzija teksta) i poruke koje ga trebaju
 * (rodjendan, ponovni termin). Poruka bez pristanka se ne salje.
 */
final class MarketingConsentTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_grant_is_versioned_idempotent_audited_and_revocable(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Klijent');
        $service = app(MarketingConsentService::class);

        $first = $service->grant($patient->id, MarketingConsent::SOURCE_PRACTICE, MarketingConsent::PURPOSE_RECALL);
        $again = $service->grant($patient->id, MarketingConsent::SOURCE_PRACTICE, MarketingConsent::PURPOSE_RECALL);

        $this->assertSame($first->id, $again->id);
        $this->assertSame('recall-v1', $first->notice_version);
        $this->assertSame($practice['user']->id, $first->recorded_by_user_id);

        $this->assertTrue($service->revoke($patient->id, MarketingConsent::PURPOSE_RECALL));
        $this->assertFalse($service->revoke($patient->id, MarketingConsent::PURPOSE_RECALL));
        $this->assertNotNull($first->fresh()?->revoked_at, 'red se ne brise');

        $actions = AccessAuditLog::query()->where('resource_type', 'marketing_consents')->pluck('action')->all();
        $this->assertContains('marketing_consent.grant', $actions);
        $this->assertContains('marketing_consent.revoke', $actions);

        // Ponovno davanje poslije opoziva pravi NOV red (nova verzija dokaza).
        $second = $service->grant($patient->id, MarketingConsent::SOURCE_PRACTICE, MarketingConsent::PURPOSE_RECALL);
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_unknown_purpose_or_source_is_rejected_and_context_is_required(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Klijent');

        try {
            app(MarketingConsentService::class)->grant($patient->id, MarketingConsent::SOURCE_PRACTICE, 'newsletter');
            $this->fail('namjena mora biti poznata');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        app(TenantContext::class)->forget();
        $this->expectException(InvalidArgumentException::class);
        app(MarketingConsentService::class)->grant($patient->id, MarketingConsent::SOURCE_PRACTICE);
    }

    public function test_tenant_a_never_sees_consents_of_tenant_b(): void
    {
        $a = $this->makeBookablePractice();
        $b = $this->makeBookablePractice();
        $this->actAs($b);
        $patientB = $this->makePatient($b['organization'], 'Klijent B');
        app(MarketingConsentService::class)->grantAll($patientB->id, MarketingConsent::SOURCE_PRACTICE);

        $this->actAs($a);

        $this->assertSame(0, MarketingConsent::query()->count());
        $this->assertNull(app(MarketingConsentService::class)->active($patientB->id, MarketingConsent::PURPOSE_RECALL));
    }

    public function test_recall_invite_is_never_sent_without_recall_consent_but_is_sent_with_it(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-12 09:00', 'Europe/Sarajevo'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Bez Pristanka');
        $old = $this->bookFor($practice, $patient, CarbonImmutable::parse('2026-01-13 10:00', 'Europe/Sarajevo'));
        app(AppointmentLifecycleService::class)->start($old);
        app(AppointmentLifecycleService::class)->complete($old);
        $this->travelTo(CarbonImmutable::parse('2026-09-01 09:00', 'Europe/Sarajevo'));

        $recall = app(RecallInviteService::class);
        $this->assertFalse($recall->due(6)[0]['consented']);
        $this->assertFalse($recall->invite($old->id), 'bez pristanka');
        $this->assertSame(0, NotificationLog::query()->where('template_key', RecallInviteService::TEMPLATE)->count());

        // Pristanak samo za rodjendan NE otvara recall.
        app(MarketingConsentService::class)->grant($patient->id, MarketingConsent::SOURCE_PRACTICE, MarketingConsent::PURPOSE_BIRTHDAY);
        $this->assertFalse($recall->invite($old->id));

        app(MarketingConsentService::class)->grant($patient->id, MarketingConsent::SOURCE_PRACTICE, MarketingConsent::PURPOSE_RECALL);
        $this->assertTrue($recall->due(6)[0]['consented']);
        $this->assertTrue($recall->invite($old->id));
        $this->assertSame(1, NotificationLog::query()->where('template_key', RecallInviteService::TEMPLATE)->where('status', 'sent')->count());
    }

    public function test_recall_command_sends_only_to_consented_clients(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-12 09:00', 'Europe/Sarajevo'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $with = $this->makePatient($practice['organization'], 'Sa Pristankom');
        $without = $this->makePatient($practice['organization'], 'Bez Pristanka');
        $lifecycle = app(AppointmentLifecycleService::class);

        foreach ([[$with, '10:00'], [$without, '11:00']] as [$patient, $time]) {
            $appointment = $this->bookFor($practice, $patient, CarbonImmutable::parse('2026-01-13 '.$time, 'Europe/Sarajevo'));
            $lifecycle->start($appointment);
            $lifecycle->complete($appointment);
        }

        app(MarketingConsentService::class)->grant($with->id, MarketingConsent::SOURCE_PRACTICE, MarketingConsent::PURPOSE_RECALL);
        $this->travelTo(CarbonImmutable::parse('2026-09-01 09:00', 'Europe/Sarajevo'));
        app(TenantContext::class)->forget();

        $this->artisanCommand('clients:recall-invites', ['--months' => 6])->assertSuccessful();
        app(TenantContext::class)->set($practice['organization']->id);

        $sentTo = NotificationLog::query()->where('template_key', RecallInviteService::TEMPLATE)->where('status', 'sent')->pluck('patient_identity_id')->all();
        $this->assertSame([$with->id], $sentTo);
    }

    public function test_recall_message_carries_a_signed_opt_out_link_without_personal_data(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Tajno Ime');
        $appointment = $this->bookFor($practice, $patient, $this->tomorrowAt());

        $message = app(ReminderMessageComposer::class)->compose($appointment->load('location', 'organization'), RecallInviteService::TEMPLATE);

        $this->assertStringContainsString('/odjava-poruka/'.$practice['organization']->id.'/'.$patient->id, $message->text);
        $this->assertStringContainsString('signature=', $message->text);
        $this->assertStringNotContainsString('Tajno', $message->text);
    }

    public function test_whatsapp_recall_uses_approved_template_unchanged_and_points_to_the_opt_out_page(): void
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'wa-'.substr((string) $practice['location']->id, 0, 8)])->save();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Tajno Ime');
        $appointment = $this->bookFor($practice, $patient, $this->tomorrowAt());

        $message = app(ReminderMessageComposer::class)->compose($appointment->load('location', 'organization'), RecallInviteService::TEMPLATE);

        // Isti broj pozicionih parametara kao odobreni sablon ({{1}} biznis, {{2}} link); {{2}} je potpisana stranica sa odjavom.
        $this->assertCount(2, $message->parameters);
        $this->assertSame($practice['organization']->public_name, $message->parameters[0]);
        $this->assertStringContainsString('/odjava-poruka/'.$practice['organization']->id.'/'.$patient->id, $message->parameters[1]);
        $this->assertStringContainsString('signature=', $message->parameters[1]);

        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $channel = new WhatsAppChannel('token', '123', templateNames: [RecallInviteService::TEMPLATE => 'recall_invite_v1']);
        $channel->send('+38761000000', $message);

        Http::assertSent(function (Request $request) use ($message): bool {
            /** @var array{template: array{name: string, components: list<array{parameters: list<array{text: string}>}>}} $body */
            $body = $request->data();
            $template = $body['template'];

            return $template['name'] === 'recall_invite_v1'
                && count($template['components'][0]['parameters']) === 2
                && $template['components'][0]['parameters'][1]['text'] === $message->parameters[1];
        });

        // Stranica sa odjavom nudi i zakazivanje, pa je jedan link dovoljan za oba ishoda.
        $this->get($message->parameters[1])->assertOk()
            ->assertSee(__('marketing.optout_submit'))
            ->assertSee(route('public.practice-profile', ['slug' => 'wa-'.substr((string) $practice['location']->id, 0, 8)]), false);
    }

    public function test_opt_out_link_get_changes_nothing_and_post_revokes_all_purposes(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Klijent');
        app(MarketingConsentService::class)->grantAll($patient->id, MarketingConsent::SOURCE_PRACTICE);
        $url = MarketingOptOutLink::url($practice['organization']->id, $patient->id);

        $this->get($url)->assertOk()->assertSee(__('marketing.optout_submit'));
        $this->assertSame(2, MarketingConsent::query()->active()->count());

        $this->post($url)->assertOk()->assertSee($practice['organization']->public_name);
        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(0, MarketingConsent::query()->active()->count());
        $this->assertSame(2, MarketingConsent::query()->whereNotNull('revoked_at')->count());
        $this->assertFalse((bool) OrganizationPatientRecord::query()->where('patient_identity_id', $patient->id)->value('marketing_opt_in'));

        // Idempotentno i bez potpisa nema pristupa.
        $this->post($url)->assertOk();
        $this->post(route('marketing.optout.store', ['organization' => $practice['organization']->id, 'identity' => $patient->id]))->assertForbidden();
    }
}
