<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Identity\PatientApiTokenService;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * API sloj za osoblje (ADR-0018).
 *
 * Ovaj test postoji prvenstveno zbog GRANICA, ne zbog sadržaja odgovora. Tri nezavisna sloja
 * moraju držati, i svaki se ovdje dokazuje odvojeno:
 *  1. token pacijenta (sposobnost `patient`) NE SMIJE proći kroz staff rute — čak ni kad
 *     pripada korisniku koji jeste osoblje;
 *  2. organizacija dolazi eksplicitno; nedostajuća, nepostojeća i tuđa daju ISTU 404
 *     (razlika bi bila enumeracija ordinacija);
 *  3. tenant izolacija (Ustav §3): osoblje ordinacije A ne vidi kartone ordinacije B kroz API.
 */
final class StaffApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_engagements_lists_only_organizations_where_user_actively_works(): void
    {
        [$orgA, $user] = $this->makeStaff();
        [$orgB] = $this->makeStaff();

        $response = $this->withToken($this->staffToken($user))
            ->getJson(route('staff.engagements'))
            ->assertOk();

        $ids = array_column((array) $response->json('data'), 'organization_id');
        $this->assertContains($orgA->id, $ids);
        $this->assertNotContains($orgB->id, $ids, 'Ordinacija u kojoj korisnik NE radi ne smije se pojaviti.');
    }

    public function test_patient_token_cannot_reach_staff_routes(): void
    {
        [, $user] = $this->makeStaff();

        // Isti korisnik, ali token izdat sa sposobnošću `patient` — mora biti odbijen.
        $patientToken = app(PatientApiTokenService::class)
            ->issue($user, 'iPhone', PatientApiTokenService::ABILITY_PATIENT)
            ->plainTextToken;

        $this->withToken($patientToken)
            ->getJson(route('staff.engagements'))
            ->assertForbidden();
    }

    public function test_missing_unknown_and_foreign_organization_all_give_the_same_404(): void
    {
        [, $user] = $this->makeStaff();
        [$foreign] = $this->makeStaff();

        $token = $this->staffToken($user);

        // Bez parametra.
        $this->withToken($token)->getJson(route('staff.patients.index'))->assertNotFound();

        // Nepostojeća organizacija.
        $this->withToken($token)
            ->getJson(route('staff.patients.index', ['organization_id' => (string) Str::uuid()]))
            ->assertNotFound();

        // Tuđa organizacija — ISTI odgovor, inače bi razlika otkrila da ordinacija postoji.
        $this->withToken($token)
            ->getJson(route('staff.patients.index', ['organization_id' => $foreign->id]))
            ->assertNotFound();
    }

    public function test_staff_sees_own_organizations_records_but_never_another_organizations(): void
    {
        [$orgA, $user] = $this->makeStaff();
        [$orgB] = $this->makeStaff();

        $mine = $this->makeRecord($orgA, 'Amina Testić');
        $foreign = $this->makeRecord($orgB, 'Tuđi Pacijent');

        $response = $this->withToken($this->staffToken($user))
            ->getJson(route('staff.patients.index', ['organization_id' => $orgA->id]))
            ->assertOk();

        $ids = array_column((array) $response->json('data'), 'id');
        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($foreign->id, $ids, 'Ustav §3: karton druge ordinacije ne smije procuriti kroz API.');

        // Ni direktnim pogađanjem ID-a.
        $this->withToken($this->staffToken($user))
            ->getJson(route('staff.patients.show', ['record' => $foreign->id, 'organization_id' => $orgA->id]))
            ->assertNotFound();
    }

    public function test_record_detail_returns_alerts_summary_but_no_clinical_note_content(): void
    {
        [$org, $user] = $this->makeStaff();
        $record = $this->makeRecord($org, 'Amina Testić', [
            ['type' => 'allergy', 'text' => 'Alergija na penicilin', 'critical' => true],
        ]);

        $response = $this->withToken($this->staffToken($user))
            ->getJson(route('staff.patients.show', ['record' => $record->id, 'organization_id' => $org->id]))
            ->assertOk();

        $this->assertSame('Amina Testić', $response->json('data.patient_name'));
        $this->assertCount(1, (array) $response->json('data.alerts'));
        // ADR-0018 v1: klinicki SADRZAJ ne izlazi na uredjaj, samo sazetak.
        $this->assertArrayNotHasKey('clinical_notes', (array) $response->json('data'));
    }

    private function staffToken(User $user): string
    {
        return app(PatientApiTokenService::class)
            ->issue($user, 'Test uređaj', PatientApiTokenService::ABILITY_STAFF)
            ->plainTextToken;
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function makeStaff(): array
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.Str::random(6),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);

        $user = User::create([
            'email' => 'osoblje-'.Str::random(8).'@test.test',
            'password_hash' => Hash::make('lozinka123'),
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

    /**
     * @param  list<array<string, mixed>>  $alerts
     */
    private function makeRecord(Organization $organization, string $name, array $alerts = []): OrganizationPatientRecord
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            function () use ($organization, $name, $alerts): OrganizationPatientRecord {
                $identity = PatientIdentity::create([
                    'legal_name_enc' => EncryptedBinary::encrypt($name),
                ]);

                // AccessEvaluator traži care_relationship prije bilo kakvog uvida u pacijenta
                // (Ustav §3) — isti fixture obrazac kao PracticeOrganizationPatientRecordResourceTest.
                PracticeRelationship::create([
                    'organization_id' => $organization->id,
                    'patient_identity_id' => $identity->id,
                    'status' => 'active',
                ]);

                return OrganizationPatientRecord::create([
                    'organization_id' => $organization->id,
                    'patient_identity_id' => $identity->id,
                    'local_record_number' => 'REC-'.Str::random(6),
                    'status' => 'active',
                    'alerts_summary' => $alerts,
                ]);
            },
        );
    }
}
