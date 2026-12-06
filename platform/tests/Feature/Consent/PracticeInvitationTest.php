<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Domain\Consent\PracticeInvitationService;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * T402 (`tasks.md`, spec.md US-08, contracts/openapi.yaml
 * "/patients/{patientId}/practice-invitations/{token}/accept"): poziv ordinacije pacijentu istice
 * i moze se iskoristiti tacno jednom; prihvatanje postavlja practice_relationships.status na
 * potvrdjeno sa metodom i vremenom verifikacije.
 */
final class PracticeInvitationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_valid_unused_unexpired_token_accepts_and_activates_relationship(): void
    {
        $organization = $this->makeOrganization();
        $patientIdentity = $this->makePatient();
        $user = $this->makeUser($patientIdentity);

        $result = app(PracticeInvitationService::class)->create($organization, $patientIdentity);

        $response = $this->actingAs($user, 'web')->postJson(
            "/patients/{$patientIdentity->id}/practice-invitations/{$result->rawToken}/accept"
        );

        $response->assertOk();
        $response->assertJson([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patientIdentity->id,
            'status' => 'active',
            'verification_method' => 'invitation_token',
        ]);

        $relationship = PracticeRelationship::withoutTenantScope()
            ->where('organization_id', $organization->id)
            ->where('patient_identity_id', $patientIdentity->id)
            ->first();

        $this->assertNotNull($relationship);
        $this->assertSame('active', $relationship->status);
        $this->assertSame('invitation_token', $relationship->verification_method);
        $this->assertNotNull($relationship->verified_at);

        $result->invitation->refresh();
        $this->assertNotNull($result->invitation->used_at);
    }

    public function test_expired_token_returns_410(): void
    {
        $organization = $this->makeOrganization();
        $patientIdentity = $this->makePatient();
        $user = $this->makeUser($patientIdentity);

        $result = app(PracticeInvitationService::class)->create($organization, $patientIdentity);
        $result->invitation->expires_at = CarbonImmutable::now()->subDay();
        $result->invitation->save();

        $response = $this->actingAs($user, 'web')->postJson(
            "/patients/{$patientIdentity->id}/practice-invitations/{$result->rawToken}/accept"
        );

        $response->assertStatus(410);
    }

    public function test_already_used_token_returns_410_on_second_attempt(): void
    {
        $organization = $this->makeOrganization();
        $patientIdentity = $this->makePatient();
        $user = $this->makeUser($patientIdentity);

        $result = app(PracticeInvitationService::class)->create($organization, $patientIdentity);

        $firstAttempt = $this->actingAs($user, 'web')->postJson(
            "/patients/{$patientIdentity->id}/practice-invitations/{$result->rawToken}/accept"
        );
        $firstAttempt->assertOk();

        $secondAttempt = $this->actingAs($user, 'web')->postJson(
            "/patients/{$patientIdentity->id}/practice-invitations/{$result->rawToken}/accept"
        );

        $secondAttempt->assertStatus(410);
    }

    public function test_different_patient_than_invited_cannot_accept(): void
    {
        $organization = $this->makeOrganization();
        $invitedPatientIdentity = $this->makePatient();
        $this->makeUser($invitedPatientIdentity);

        $otherPatientIdentity = $this->makePatient();
        $otherUser = $this->makeUser($otherPatientIdentity);

        $result = app(PracticeInvitationService::class)->create($organization, $invitedPatientIdentity);

        // "Drugi pacijent" pokusava da prihvati poziv POD SVOJIM VLASTITIM patientId-em (svojim
        // stvarnim identitetom) — poziv u bazi ipak pripada $invitedPatientIdentity, ne njemu, pa
        // servis mora odbiti bez obzira sto je putanja interno konzistentna sa autentikovanim
        // korisnikom.
        $response = $this->actingAs($otherUser, 'web')->postJson(
            "/patients/{$otherPatientIdentity->id}/practice-invitations/{$result->rawToken}/accept"
        );

        $response->assertStatus(410);

        $relationship = PracticeRelationship::withoutTenantScope()
            ->where('organization_id', $organization->id)
            ->where('patient_identity_id', $otherPatientIdentity->id)
            ->first();
        $this->assertNull($relationship);
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $organization = $this->makeOrganization();
        $patientIdentity = $this->makePatient();
        $this->makeUser($patientIdentity);

        $result = app(PracticeInvitationService::class)->create($organization, $patientIdentity);

        $response = $this->postJson(
            "/patients/{$patientIdentity->id}/practice-invitations/{$result->rawToken}/accept"
        );

        $response->assertStatus(401);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.uniqid(),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }

    private function makePatient(): PatientIdentity
    {
        return PatientIdentity::create([]);
    }

    private function makeUser(PatientIdentity $patientIdentity): User
    {
        $user = User::create([
            'email' => 'pacijent-'.uniqid().'@test.test',
            'password_hash' => null,
            'locale' => 'bs',
        ]);

        $patientIdentity->user_id = $user->id;
        $patientIdentity->save();

        return $user;
    }
}
