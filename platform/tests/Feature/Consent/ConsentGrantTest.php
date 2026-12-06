<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Domain\Consent\ConsentGrantService;
use App\Enums\ConsentStatus;
use App\Models\Encounter;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\Provider;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * T403 acceptance (tasks.md): saglasnost (`consent_grants`) je granularna po `scopes`, opoziva i
 * vremenski ogranicena (`valid_until`); povlacenje (`revoked_at`) prekida BUDUCI pristup, ali ne
 * brise vec nastalu dokumentaciju ordinacije.
 *
 * `App\Domain\Consent\ConsentGrantService` je jedino mjesto koje smije pisati u `consent_grants`
 * — `App\Support\Authorization\AccessEvaluator` (vec dokazano u
 * tests/Feature/Authorization/AccessEvaluatorTest.php) samo cita. Posljednji test ovdje zatvara
 * krug izmedju to dvoje: dokazuje da revoke() stvarno mijenja ono sto AccessEvaluator/EncounterPolicy
 * vide, ne samo da se DB kolona promijenila.
 */
final class ConsentGrantTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Isti razlog kao AccessEvaluatorTest::setUp() — sprecava curenje TenantContext stanja
        // izmedju testova.
        app(TenantContext::class)->forget();
    }

    public function test_grant_creates_active_grant_with_specified_scopes(): void
    {
        $patient = PatientIdentity::create([]);
        $recipient = $this->makeOrganization();

        $grant = app(ConsentGrantService::class)->grant(
            patient: $patient,
            recipientOrganizationId: $recipient->id,
            sourceOrganizationIds: [],
            scopes: ['allergies', 'documents'],
            purpose: 'treatment',
            noticeVersion: 'v1',
        );

        $this->assertTrue($grant->exists);
        $this->assertSame(ConsentStatus::Active, $grant->status);
        $this->assertSame(['allergies', 'documents'], $grant->scopes);
        $this->assertSame($recipient->id, $grant->recipient_organization_id);
        $this->assertNull($grant->revoked_at);
        $this->assertDatabaseHas('consent_grants', [
            'id' => $grant->id,
            'status' => 'active',
        ]);
    }

    public function test_grant_rejects_unknown_scope(): void
    {
        $patient = PatientIdentity::create([]);
        $recipient = $this->makeOrganization();

        $this->expectException(InvalidArgumentException::class);

        app(ConsentGrantService::class)->grant(
            patient: $patient,
            recipientOrganizationId: $recipient->id,
            sourceOrganizationIds: [],
            scopes: ['not_a_real_scope'],
            purpose: 'treatment',
            noticeVersion: 'v1',
        );
    }

    public function test_revoke_sets_status_and_revoked_at_without_touching_clinical_records(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $this->makePracticeRelationship($organization, $patient);
        $encounter = $this->makeEncounter($organization, $patient, $this->makeProvider());

        $grant = app(ConsentGrantService::class)->grant(
            patient: $patient,
            recipientOrganizationId: $organization->id,
            sourceOrganizationIds: [],
            scopes: ['dental_history'],
            purpose: 'treatment',
            noticeVersion: 'v1',
        );

        $revoked = app(ConsentGrantService::class)->revoke($grant);

        $this->assertSame(ConsentStatus::Revoked, $revoked->status);
        $this->assertNotNull($revoked->revoked_at);

        // T403 acceptance: povlacenje ne dira vec nastalu klinicku dokumentaciju ordinacije —
        // encounter kreiran PRIJE opoziva mora ostati potpuno netaknut.
        $this->assertDatabaseHas('encounters', [
            'id' => $encounter->id,
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
        ]);
        // Encounter::find() bi zahtijevao TenantContext (BelongsToTenant global scope) — ovaj
        // test namjerno ne postavlja tenant kontekst (nije njegov fokus), pa se koristi isti
        // "withoutTenantScope" izlaz kao AccessEvaluator za citanje van trenutnog tenant konteksta.
        $this->assertNotNull(Encounter::withoutTenantScope()->find($encounter->id));
    }

    /**
     * Zatvara krug sa AccessEvaluatorTest: dokazuje da revoke() stvarno integriše sa formulom
     * pristupa (EncounterPolicy → AccessEvaluator::evaluateCareRelationship), ne samo da je DB
     * kolona promijenjena. Organizacija primaoca (B) NEMA sopstveni practice_relationship za
     * pacijenta — jedini razlog zašto B smije vidjeti encounter ordinacije A je aktivan
     * ConsentGrant.
     */
    public function test_revoke_stops_future_cross_tenant_access_via_encounter_policy(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $user = User::create(['email' => 'specialist-'.uniqid().'@example.test']);
        $this->makeMembership($organizationB, $user, 'external_specialist');

        $patient = PatientIdentity::create([]);
        $this->makePracticeRelationship($organizationA, $patient);
        $encounter = $this->makeEncounter($organizationA, $patient, $this->makeProvider());

        $grant = app(ConsentGrantService::class)->grant(
            patient: $patient,
            recipientOrganizationId: $organizationB->id,
            sourceOrganizationIds: [$organizationA->id],
            scopes: ['dental_history'],
            purpose: 'treatment',
            noticeVersion: 'v1',
        );

        app(TenantContext::class)->set($organizationB->id);

        $this->assertTrue(Gate::forUser($user)->allows('view', $encounter));

        app(ConsentGrantService::class)->revoke($grant);

        $this->assertFalse(Gate::forUser($user)->allows('view', $encounter));
        $this->assertTrue(Gate::forUser($user)->denies('view', $encounter));
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.uniqid(),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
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

    private function makePracticeRelationship(Organization $organization, PatientIdentity $patient): PracticeRelationship
    {
        return PracticeRelationship::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'status' => 'active',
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
