<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Clinical\Triage\TriageAlreadyReviewedException;
use App\Domain\Clinical\Triage\TriageReviewService;
use App\Domain\Clinical\Triage\TriageService;
use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\TriageAssessments\Pages\ListTriageAssessments;
use App\Filament\Practice\Resources\TriageAssessments\Pages\ViewTriageAssessment;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\TriageAssessment;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * T603 — Filament "Practice" panel review-only resurs za trijažni rezultat
 * (App\Filament\Practice\Resources\TriageAssessments\TriageAssessmentResource).
 *
 * Dokazuje:
 *   (a) tenant izolacija kroz ListTriageAssessments (isti obrazac kao
 *       PracticeProcedureResourceTest) — Ustav §3;
 *   (b) osoblje moze "Pregledati" (potvrditi) trijazni rezultat, sto postavlja
 *       reviewed_by/reviewed_at preko TriageReviewService (T603);
 *   (c) ponovni pregled je odbijen (TriageAlreadyReviewedException), akcija se vise ne nudi;
 *   (d) UI NIKAD ne koristi rijec koja implicira dijagnozu (Ustav §1) — provjereno grep-om nad
 *       stvarno renderovanim HTML-om View stranice, ne samo opisnom tvrdnjom.
 */
final class PracticeTriageAssessmentResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_organizations_triage_but_not_other_organizations(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        $patientA = $this->makePatientWithRelationship($organizationA);
        $assessmentA = $this->assessFor($organizationA, $patientA, 'Jak bol u zubu vec dva dana.', ['pain_intensity' => 8]);

        $patientB = $this->makePatientWithRelationship($organizationB);
        $assessmentB = app(TenantContext::class)->runFor(
            $organizationB->id,
            fn () => $this->assessFor($organizationB, $patientB, 'Jak bol u zubu vec dva dana.', ['pain_intensity' => 8]),
        );

        // Vracamo se na kontekst ordinacije A za samu Filament provjeru liste.
        app(TenantContext::class)->set($organizationA->id);

        Livewire::test(ListTriageAssessments::class)
            ->assertCanSeeTableRecords([$assessmentA])
            ->assertCanNotSeeTableRecords([$assessmentB]);
    }

    public function test_staff_can_review_triage_assessment_via_pregledaj_action(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $patient = $this->makePatientWithRelationship($organization);
        $assessment = $this->assessFor($organization, $patient, 'Umjeren bol posljednja dva dana.', ['pain_intensity' => 5]);

        $this->assertNull($assessment->reviewed_by);

        Livewire::test(ListTriageAssessments::class)
            ->assertTableActionVisible('review', $assessment)
            ->callTableAction('review', $assessment)
            ->assertNotified('Trijažni rezultat pregledan');

        $reviewed = TriageAssessment::query()->findOrFail($assessment->id);
        $this->assertSame($user->id, $reviewed->reviewed_by);
        $this->assertNotNull($reviewed->reviewed_at);
    }

    public function test_review_action_is_hidden_once_already_reviewed_and_second_review_is_rejected(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $patient = $this->makePatientWithRelationship($organization);
        $assessment = $this->assessFor($organization, $patient, 'Ispao mi je zub nakon pada.', null);

        app(TriageReviewService::class)->review($assessment, $user);

        Livewire::test(ListTriageAssessments::class)
            ->assertTableActionHidden('review', $assessment);

        $fresh = $assessment->fresh();
        $this->assertNotNull($fresh);

        $this->expectException(TriageAlreadyReviewedException::class);
        app(TriageReviewService::class)->review($fresh, $user);
    }

    public function test_view_page_never_renders_diagnosis_implying_language(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $patient = $this->makePatientWithRelationship($organization);
        $assessment = $this->assessFor($organization, $patient, 'Trauma glave, gubitak svijesti.', null);

        $html = Livewire::test(ViewTriageAssessment::class, ['record' => $assessment->getRouteKey()])->html();

        $this->assertStringNotContainsStringIgnoringCase('dijagnoz', $html);
    }

    /**
     * @param  array<string, mixed>|null  $structuredAnswers
     */
    private function assessFor(Organization $organization, PatientIdentity $patient, string $freeText, ?array $structuredAnswers): TriageAssessment
    {
        return app(TriageService::class)->assess(
            freeText: $freeText,
            structuredAnswers: $structuredAnswers,
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
        )->assessment;
    }

    private function makePatientWithRelationship(Organization $organization): PatientIdentity
    {
        $patient = PatientIdentity::create([]);

        app(TenantContext::class)->runFor(
            $organization->id,
            fn () => PracticeRelationship::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $patient->id,
                'status' => 'active',
            ]),
        );

        return $patient;
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function makeOwnerAdmin(): array
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.Str::random(6),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);

        $user = User::create([
            'email' => 'owner-'.Str::random(8).'@example.test',
            'password_hash' => bcrypt('secret'),
            'locale' => 'bs',
        ]);

        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => Role::OwnerAdmin->value,
            'active_from' => now()->subDay()->toDateString(),
        ]);

        return [$organization, $user];
    }
}
