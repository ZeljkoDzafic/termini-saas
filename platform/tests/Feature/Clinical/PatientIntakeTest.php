<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Filament\Practice\Resources\PatientIntakes\Pages\ListPatientIntakes;
use App\Filament\Practice\Resources\PatientIntakes\Pages\ViewPatientIntake;
use App\Livewire\Public\PatientIntakeForm;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIntake;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-16 — samoprijava novog pacijenta preko QR koda.
 */
final class PatientIntakeTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_form_only_opens_with_signed_link(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->forget();

        $this->get('/prijava/'.$practice['location']->id)->assertForbidden();
        $this->get(URL::signedRoute('public.intake', ['location' => $practice['location']->id]))
            ->assertOk()
            ->assertSee(__('ui.intake_title'));
    }

    public function test_submitted_intake_is_encrypted_and_scoped_to_practice(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->forget();
        RateLimiter::clear('patient-intake|127.0.0.1');

        $form = Livewire::test(PatientIntakeForm::class, ['location' => $practice['location']->id]);
        $form->set('name', 'Novi Pacijent');
        $form->set('dateOfBirth', '1990-05-04');
        $form->set('contact', '061 111 222');
        $form->set('allergies', 'penicilin');
        $form->set('conditions', ['blood_thinners']);
        $form->set('privacy', true);
        $form->call('submit');
        $form->assertHasNoErrors();
        $form->assertSet('done', true);

        app(TenantContext::class)->set($practice['organization']->id);
        $intake = PatientIntake::query()->sole();
        $stored = DB::table('patient_intakes')->where('id', $intake->id)->value('questionnaire_enc');
        $bytes = is_resource($stored) ? (string) stream_get_contents($stored, null, 0) : (is_string($stored) ? $stored : '');
        $this->assertStringNotContainsString('penicilin', $bytes);
        $this->assertSame('penicilin', PatientIntakeService::decrypt($intake)['answers']['allergies']);
        $this->assertSame(['blood_thinners'], PatientIntakeService::decrypt($intake)['answers']['conditions']);
    }

    public function test_staff_accepts_intake_and_record_is_created(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $intake = app(PatientIntakeService::class)->submit($practice['location'], 'Prihvacen Pacijent', '1985-01-01', '061', [
            'reason' => 'kontrola', 'allergies' => '', 'medications' => '', 'conditions' => [], 'pregnant' => false, 'notes' => '',
        ]);

        Livewire::test(ListPatientIntakes::class)->assertCanSeeTableRecords([$intake]);
        $view = Livewire::test(ViewPatientIntake::class, ['record' => $intake->getRouteKey()]);
        $view->assertSee('Prihvacen Pacijent');
        $view->callAction('accept', ['patient' => 'new']);

        $intake->refresh();
        $this->assertSame('accepted', $intake->status);
        $this->assertNotNull($intake->patient_identity_id);
        $record = OrganizationPatientRecord::query()->where('patient_identity_id', $intake->patient_identity_id)->sole();
        $this->assertFalse($record->anamnesisStale(), 'Prihvacena samoprijava = svjeza anamneza.');
        app(AuditLogger::class)->flush();
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'patient_intake.viewed')->where('resource_id', $intake->id)->exists());
    }

    public function test_reject_wipes_health_and_contact_data(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $intake = app(PatientIntakeService::class)->submit($practice['location'], 'Odbijen', '1985-01-01', '061', [
            'reason' => '', 'allergies' => 'lateks', 'medications' => '', 'conditions' => [], 'pregnant' => false, 'notes' => '',
        ]);

        $view = Livewire::test(ViewPatientIntake::class, ['record' => $intake->getRouteKey()]);
        $view->callAction('reject');

        $intake->refresh();
        $this->assertSame('rejected', $intake->status);
        $this->assertNull($intake->questionnaire_enc);
        $this->assertNull($intake->contact_enc);
    }

    public function test_duplicate_candidates_never_include_other_practices_patients(): void
    {
        $other = $this->makeBookablePractice();
        $this->actAs($other);
        $foreign = app(PatientRegistrar::class)->register(['legal_name' => 'Ista Osoba', 'date_of_birth' => '1980-02-02'], $other['organization']->id);

        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $intake = app(PatientIntakeService::class)->submit($practice['location'], 'Ista Osoba', '1980-02-02', '061', [
            'reason' => '', 'allergies' => '', 'medications' => '', 'conditions' => [], 'pregnant' => false, 'notes' => '',
        ]);

        $this->assertSame([], app(PatientIntakeService::class)->candidates($intake));
    }
}
