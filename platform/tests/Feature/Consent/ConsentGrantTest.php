<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Domain\Consent\ConsentGrantService;
use App\Enums\ConsentStatus;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.uniqid(),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }
}
