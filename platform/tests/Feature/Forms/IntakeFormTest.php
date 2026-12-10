<?php

declare(strict_types=1);

namespace Tests\Feature\Forms;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Domain\Forms\IntakeConsentService;
use App\Domain\Presets\PresetApplier;
use App\Domain\Presets\PresetSelection;
use App\Livewire\Public\PatientIntakeForm;
use App\Models\IntakeConsent;
use App\Models\PatientIntake;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 004 X15: generička forma prvog dolaska po djelatnosti, saglasnost sa verzijom i opozivom,
 * bez zdravstvenih pitanja osim u physio/massage_spa/tattoo (opciono, uz saglasnost).
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class IntakeFormTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /**
     * @return Practice
     */
    private function practice(?string $preset): array
    {
        app()->setLocale('bs');
        $practice = $this->makeBookablePractice();
        app(SubscriptionService::class)->startTrial($practice['organization'], 'start');

        if ($preset !== null) {
            app(PresetApplier::class)->apply($practice['organization']->id, $preset, PresetSelection::all('bs'));
        }

        app(TenantContext::class)->forget();

        return $practice;
    }

    private function stored(string $organizationId): PatientIntake
    {
        return app(TenantContext::class)->runFor($organizationId, fn (): PatientIntake => PatientIntake::query()->orderByDesc('id')->firstOrFail());
    }

    public function test_default_form_has_no_health_questions(): void
    {
        $practice = $this->practice(null);

        $page = Livewire::test(PatientIntakeForm::class, ['location' => $practice['location']->id]);
        $page->assertOk();
        $page->assertSee(__('intake_forms.visit_reason'));
        $page->assertDontSee(__('ui.intake_allergies'));
        $page->assertDontSee(__('ui.intake_condition_heart'));

        $page->set('name', 'Ana Test')->set('contact', '061111222')->set('privacy', true)
            ->set('answers.visit_reason', 'Prvi dolazak')->call('submit')->assertHasNoErrors();

        $intake = $this->stored($practice['organization']->id);
        $data = PatientIntakeService::decrypt($intake);
        $this->assertSame('Ana Test', $data['name']);
        $this->assertSame([['label' => (string) __('intake_forms.visit_reason'), 'value' => 'Prvi dolazak', 'health' => false]], $data['form']);

        app(TenantContext::class)->set($practice['organization']->id);
        $consent = IntakeConsent::query()->where('patient_intake_id', $intake->id)->sole();
        $this->assertSame('privacy', $consent->scope);
        $this->assertSame(IntakeConsentService::version(), $consent->consent_version);
        $this->assertSame(hash('sha256', __('ui.intake_privacy')), $consent->text_sha256);
    }

    public function test_salon_preset_form_has_no_health_fields_and_physio_health_needs_consent(): void
    {
        $salon = $this->practice('salon');
        $salonPage = Livewire::test(PatientIntakeForm::class, ['location' => $salon['location']->id]);
        $salonPage->assertDontSee(__('presets.physio.fields.pain_areas'));
        $salonPage->assertDontSee(__('ui.intake_allergies'));

        $physio = $this->practice('physio');
        $page = Livewire::test(PatientIntakeForm::class, ['location' => $physio['location']->id]);
        $page->assertSee(__('presets.physio.fields.health_consent'));
        $page->assertDontSee(__('presets.physio.fields.pain_areas'), 'zdravstvena polja se otvaraju tek uz saglasnost');

        // Bez saglasnosti: poslani zdravstveni odgovor se odbacuje.
        $page->set('name', 'Pero Test')->set('contact', 'p@example.test')->set('privacy', true)
            ->set('answers.pain_areas', 'Leđa')->set('answers.visit_reason', 'Bol')->call('submit')->assertHasNoErrors();
        $data = PatientIntakeService::decrypt($this->stored($physio['organization']->id));
        $this->assertSame(['Bol'], array_column($data['form'], 'value'));

        // Sa saglasnosti: zdravstveni odgovor se cuva i oznacen je kao zdravstveni.
        $second = Livewire::test(PatientIntakeForm::class, ['location' => $physio['location']->id]);
        $second->set('name', 'Mara Test')->set('contact', 'm@example.test')->set('privacy', true)
            ->set('consents.health_consent', true)->set('answers.pain_areas', 'Koljeno')->call('submit')->assertHasNoErrors();
        $intake = $this->stored($physio['organization']->id);
        $form = PatientIntakeService::decrypt($intake)['form'];
        $this->assertTrue($form[0]['health']);
        app(TenantContext::class)->set($physio['organization']->id);
        $this->assertEqualsCanonicalizing(['health', 'privacy'], IntakeConsent::query()->where('patient_intake_id', $intake->id)->pluck('scope')->all());
    }

    public function test_revoking_health_consent_deletes_health_answers_and_is_recorded(): void
    {
        $physio = $this->practice('physio');
        Livewire::test(PatientIntakeForm::class, ['location' => $physio['location']->id])
            ->set('name', 'Mara Test')->set('contact', 'm@example.test')->set('privacy', true)
            ->set('consents.health_consent', true)->set('answers.pain_areas', 'Koljeno')->set('answers.visit_reason', 'Trening')->call('submit');

        $intake = $this->stored($physio['organization']->id);
        app(TenantContext::class)->set($physio['organization']->id);
        $consent = IntakeConsent::query()->where('patient_intake_id', $intake->id)->where('scope', 'health')->firstOrFail();

        $revoked = app(IntakeConsentService::class)->revoke($consent, 'na zahtjev klijenta');

        $this->assertNotNull($revoked->revoked_at);
        $this->assertSame('na zahtjev klijenta', $revoked->revoked_reason);
        $form = PatientIntakeService::decrypt($intake->refresh())['form'];
        $this->assertSame(['Trening'], array_column($form, 'value'), 'zdravstveni odgovor je obrisan, ostali ostaju');

        // Ponovni opoziv je bez efekta.
        app(IntakeConsentService::class)->revoke($revoked);
        app(AuditLogger::class)->flush();
        $this->assertSame(1, DB::table('access_audit_logs')->where('action', 'patient_intake.consent_revoked')->where('acting_organization_id', $physio['organization']->id)->count());
    }

    public function test_revoking_privacy_consent_rejects_pending_intake(): void
    {
        $practice = $this->practice(null);
        Livewire::test(PatientIntakeForm::class, ['location' => $practice['location']->id])
            ->set('name', 'Ana Test')->set('contact', '061111222')->set('privacy', true)->call('submit');
        $intake = $this->stored($practice['organization']->id);
        app(TenantContext::class)->set($practice['organization']->id);

        app(IntakeConsentService::class)->revoke(IntakeConsent::query()->where('patient_intake_id', $intake->id)->firstOrFail());

        $this->assertSame('rejected', $intake->refresh()->status);
        $this->assertNull($intake->questionnaire_enc, 'upitnik je obrisan');
    }

    public function test_required_privacy_and_tenant_isolation_of_consents(): void
    {
        $a = $this->practice(null);
        $b = $this->practice(null);

        Livewire::test(PatientIntakeForm::class, ['location' => $a['location']->id])
            ->set('name', 'Ana Test')->set('contact', '061111222')->call('submit')->assertHasErrors(['privacy']);

        Livewire::test(PatientIntakeForm::class, ['location' => $a['location']->id])
            ->set('name', 'Ana Test')->set('contact', '061111222')->set('privacy', true)->call('submit')->assertHasNoErrors();

        app(TenantContext::class)->set($b['organization']->id);
        $this->assertSame(0, IntakeConsent::query()->count(), 'biznis B ne vidi saglasnosti biznisa A');
    }
}
