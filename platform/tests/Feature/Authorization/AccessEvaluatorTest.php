<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Enums\ConsentStatus;
use App\Models\ConsentGrant;
use App\Models\Encounter;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\Provider;
use App\Models\User;
use App\Support\Authorization\AccessEvaluator;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;
use App\Support\Authorization\RecordScope;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * tasks.md T103/T404 — dokazuje formulu pristupa iz docs/security/SECURITY-PRIVACY.md § "Model
 * pristupa" (Ustav §3) end-to-end kroz AccessEvaluator::evaluate(), ne samo pojedinacne faktore
 * u izolaciji (za role_permission u izolaciji vidi tests/Unit/Authorization/RolePermissionMapTest).
 *
 *   allow = tenant_membership ∧ role_permission ∧ care_relationship ∧ purpose ∧ record_scope
 *
 * Ovaj kod (app/Support/Authorization/*, app/Policies/*) je vec implementiran ali NIJE imao
 * nijedan test prije ovog fajla — sigurnosno kriticna logika, tretirana s tim u vidu (nema novih
 * funkcionalnosti ovdje, samo dokaz da postojece ponasanje radi kako je specifikovano).
 */
final class AccessEvaluatorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // AccessEvaluator sam po sebi ne cita TenantContext (prima Organization eksplicitno),
        // ali EncounterPolicy (testovi na kraju ovog fajla) cita trenutni tenant kroz njega —
        // eksplicitan forget() na pocetku sprecava curenje stanja izmedju testova.
        app(TenantContext::class)->forget();
    }

    public function test_allowed_when_membership_role_purpose_and_care_relationship_all_pass(): void
    {
        $organization = $this->makeOrganization();
        $user = $this->makeUser();
        $this->makeMembership($organization, $user, 'dentist');

        $patient = $this->makePatient();
        $this->makePracticeRelationship($organization, $patient);

        $decision = app(AccessEvaluator::class)->evaluate(
            $user,
            $organization,
            Permission::ClinicalRead,
            Purpose::Treatment,
            RecordScope::Clinical,
            $patient,
        );

        $this->assertTrue($decision->allowed, $decision->reason);
        $this->assertTrue($decision->tenantMembership);
        $this->assertTrue($decision->rolePermission);
        $this->assertTrue($decision->careRelationship);
        $this->assertTrue($decision->purpose);
        $this->assertTrue($decision->recordScope);
        $this->assertSame('allowed', $decision->reason);
    }

    /**
     * Korisnik ima aktivnu ulogu, ali u DRUGOJ organizaciji — tenant_membership faktor mora
     * pasti za organizaciju koja se stvarno provjerava, bez obzira sto korisnik "negdje" ima
     * ispravnu ulogu (Ustav §3: clanstvo se provjerava po tacno toj organizaciji, ne globalno).
     */
    public function test_denied_when_user_has_no_membership_in_target_organization(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();
        $user = $this->makeUser();
        $this->makeMembership($organizationB, $user, 'dentist');

        $decision = app(AccessEvaluator::class)->evaluate(
            $user,
            $organizationA,
            Permission::ClinicalRead,
            Purpose::Treatment,
            RecordScope::Clinical,
            null,
        );

        $this->assertFalse($decision->allowed);
        $this->assertFalse($decision->tenantMembership);
        $this->assertFalse($decision->rolePermission);
        $this->assertStringContainsString('tenant_membership', $decision->reason);
    }

    /**
     * T404 acceptance kriterij: "ordinacija ne moze vidjeti zapis drugog tenanta bez vazece
     * dozvole". Organizacija bez SOPSTVENOG practice_relationships reda I bez aktivnog
     * consent_grant reda ne smije citati pacijentov zapis — cak i ako uloga/dozvola inace
     * dozvoljava. Isti scenario postaje dozvoljen cim postoji aktivan ConsentGrant.
     */
    public function test_care_relationship_denies_without_relationship_or_consent_then_allows_with_active_consent_grant(): void
    {
        $organization = $this->makeOrganization();
        $user = $this->makeUser();
        $this->makeMembership($organization, $user, 'external_specialist');

        $patient = $this->makePatient();
        // Namjerno: nema PracticeRelationship ni ConsentGrant za ovu organizaciju.

        $denied = app(AccessEvaluator::class)->evaluate(
            $user,
            $organization,
            Permission::ClinicalRead,
            Purpose::Treatment,
            RecordScope::Clinical,
            $patient,
        );

        $this->assertFalse($denied->allowed);
        $this->assertTrue($denied->tenantMembership);
        $this->assertTrue($denied->rolePermission);
        $this->assertFalse($denied->careRelationship);
        $this->assertStringContainsString('care_relationship', $denied->reason);

        $this->makeConsentGrant(
            patient: $patient,
            recipient: $organization,
            status: ConsentStatus::Active,
            validFrom: CarbonImmutable::now()->subDay(),
            validUntil: null,
        );

        $allowed = app(AccessEvaluator::class)->evaluate(
            $user,
            $organization,
            Permission::ClinicalRead,
            Purpose::Treatment,
            RecordScope::Clinical,
            $patient,
        );

        $this->assertTrue($allowed->allowed, $allowed->reason);
        $this->assertTrue($allowed->careRelationship);
    }

    public function test_expired_consent_grant_does_not_grant_access(): void
    {
        $organization = $this->makeOrganization();
        $user = $this->makeUser();
        $this->makeMembership($organization, $user, 'external_specialist');

        $patient = $this->makePatient();
        $this->makeConsentGrant(
            patient: $patient,
            recipient: $organization,
            status: ConsentStatus::Active,
            validFrom: CarbonImmutable::now()->subDays(30),
            // Isteklo juce.
            validUntil: CarbonImmutable::now()->subDay(),
        );

        $decision = app(AccessEvaluator::class)->evaluate(
            $user,
            $organization,
            Permission::ClinicalRead,
            Purpose::Treatment,
            RecordScope::Clinical,
            $patient,
        );

        $this->assertFalse($decision->allowed);
        $this->assertFalse($decision->careRelationship);
    }

    /**
     * purpose faktor: ista dozvola (clinical.sign) postoji, ali svrha "scheduling" nije medju
     * dozvoljenim svrhama za ClinicalSign (Permission::allowedPurposes) — mora pasti nezavisno
     * od toga sto su preostala cetiri faktora ispravna.
     */
    public function test_purpose_not_allowed_for_permission_denies_access(): void
    {
        $organization = $this->makeOrganization();
        $user = $this->makeUser();
        $this->makeMembership($organization, $user, 'dentist');

        $patient = $this->makePatient();
        $this->makePracticeRelationship($organization, $patient);

        $decision = app(AccessEvaluator::class)->evaluate(
            $user,
            $organization,
            Permission::ClinicalSign,
            Purpose::Scheduling,
            RecordScope::Clinical,
            $patient,
        );

        $this->assertFalse($decision->allowed);
        $this->assertTrue($decision->tenantMembership);
        $this->assertTrue($decision->rolePermission);
        $this->assertFalse($decision->purpose);
        $this->assertStringContainsString('purpose', $decision->reason);
    }

    /**
     * record_scope faktor: "clinical.read" prirodno pripada RecordScope::Clinical
     * (Permission::defaultScope) — trazenje istog permission-a pod pogresnim opsegom
     * (Administrative) mora pasti, cak i kad su role/purpose/care_relationship ispravni.
     */
    public function test_record_scope_mismatch_denies_access(): void
    {
        $organization = $this->makeOrganization();
        $user = $this->makeUser();
        $this->makeMembership($organization, $user, 'dentist');

        $patient = $this->makePatient();
        $this->makePracticeRelationship($organization, $patient);

        $decision = app(AccessEvaluator::class)->evaluate(
            $user,
            $organization,
            Permission::ClinicalRead,
            Purpose::Treatment,
            RecordScope::Administrative,
            $patient,
        );

        $this->assertFalse($decision->allowed);
        $this->assertFalse($decision->recordScope);
        $this->assertStringContainsString('record_scope', $decision->reason);
    }

    /**
     * Zatvara krug izmedju "formula je ispravna" i "stvarno je ozicena na Gate" — isti poziv koji
     * bi napravio kontroler/Filament resurs (Gate::forUser($user)->allows('view', $encounter)),
     * ne AccessEvaluator direktno. EncounterPolicy::view() delegira preko
     * Policies\Concerns\EvaluatesAccess::decide() koji cita TRENUTNI TenantContext, ne
     * $encounter->organization_id — zato se kontekst mora eksplicitno postaviti.
     */
    public function test_encounter_policy_view_allows_when_formula_passes(): void
    {
        $organization = $this->makeOrganization();
        $user = $this->makeUser();
        $this->makeMembership($organization, $user, 'dentist');

        $patient = $this->makePatient();
        $this->makePracticeRelationship($organization, $patient);
        $encounter = $this->makeEncounter($organization, $patient, $this->makeProvider());

        app(TenantContext::class)->set($organization->id);

        $this->assertTrue(Gate::forUser($user)->allows('view', $encounter));
    }

    /**
     * T404 kroz stvaran Gate poziv: acting organizacija (TenantContext) je organizacija B, koja
     * NEMA sopstveni practice_relationship niti consent_grant za ovog pacijenta — iako korisnik
     * ima aktivnu dentist ulogu bas u organizaciji B. Ordinacija B ne smije vidjeti zapis
     * ordinacije A.
     */
    public function test_encounter_policy_view_denies_cross_tenant_access_without_consent(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $user = $this->makeUser();
        $this->makeMembership($organizationB, $user, 'dentist');

        $patient = $this->makePatient();
        $this->makePracticeRelationship($organizationA, $patient);
        $encounter = $this->makeEncounter($organizationA, $patient, $this->makeProvider());

        app(TenantContext::class)->set($organizationB->id);

        $this->assertFalse(Gate::forUser($user)->allows('view', $encounter));
        $this->assertTrue(Gate::forUser($user)->denies('view', $encounter));
    }

    /**
     * role_permission faktor kroz Gate: reception nema ClinicalRead (RolePermissionMapTest),
     * pa ni u sopstvenoj organizaciji, sa vazecim care_relationship, ne smije vidjeti encounter.
     */
    public function test_encounter_policy_view_denies_role_without_clinical_read(): void
    {
        $organization = $this->makeOrganization();
        $user = $this->makeUser();
        $this->makeMembership($organization, $user, 'reception');

        $patient = $this->makePatient();
        $this->makePracticeRelationship($organization, $patient);
        $encounter = $this->makeEncounter($organization, $patient, $this->makeProvider());

        app(TenantContext::class)->set($organization->id);

        $this->assertFalse(Gate::forUser($user)->allows('view', $encounter));
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.uniqid(),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }

    private function makeUser(): User
    {
        return User::create(['email' => 'user-'.uniqid().'@example.test']);
    }

    private function makeMembership(Organization $organization, User $user, string $role): OrganizationMembership
    {
        return OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => $role,
            'active_from' => CarbonImmutable::now()->subDay()->toDateString(),
            'active_until' => null,
        ]);
    }

    private function makePatient(): PatientIdentity
    {
        return PatientIdentity::create([]);
    }

    private function makePracticeRelationship(Organization $organization, PatientIdentity $patient, string $status = 'active'): PracticeRelationship
    {
        return PracticeRelationship::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'status' => $status,
        ]);
    }

    private function makeConsentGrant(
        PatientIdentity $patient,
        Organization $recipient,
        ConsentStatus $status,
        CarbonImmutable $validFrom,
        ?CarbonImmutable $validUntil,
    ): ConsentGrant {
        return ConsentGrant::create([
            'patient_identity_id' => $patient->id,
            'recipient_organization_id' => $recipient->id,
            'source_organization_ids' => [],
            'scopes' => ['clinical.read'],
            'purpose' => 'treatment',
            'status' => $status,
            'valid_from' => $validFrom,
            'valid_until' => $validUntil,
            'notice_version' => 'v1',
        ]);
    }

    private function makeProvider(): Provider
    {
        return Provider::create(['display_name' => 'Dr. Test '.uniqid()]);
    }

    private function makeEncounter(Organization $organization, PatientIdentity $patient, Provider $provider): Encounter
    {
        return Encounter::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'provider_id' => $provider->id,
            'started_at' => CarbonImmutable::now(),
        ]);
    }
}
