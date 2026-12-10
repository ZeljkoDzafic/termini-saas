<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Domain\Integration\ApiKeyService;
use App\Domain\Notifications\Marketing\MarketingOptOutLink;
use App\Domain\Privacy\AccountDeletionService;
use App\Models\AccountDeletionRequest;
use App\Models\ClientNote;
use App\Models\Location;
use App\Models\MarketingConsent;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Novi tokovi koji citaju/pisu van uobicajenog tenant konteksta, provjereni pod PRODUKCIJSKOM DB ulogom
 * (bez SUPERUSER/BYPASSRLS): odjava iz marketinga (javni link), brisanje naloga (klijent, vlasnik) i API kljuc.
 * Seed ide kao vlasnik baze; tok pod testom kao ograničena rola.
 */
final class NewFlowsRestrictedRoleTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;
    use RestrictedDatabaseRole;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->prepareRestrictedRole();
    }

    public function test_marketing_opt_out_link_revokes_consent_under_restricted_role(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        PracticeRelationship::create(['organization_id' => $organization->id, 'patient_identity_id' => $patient->id, 'status' => 'active']);
        OrganizationPatientRecord::create(['organization_id' => $organization->id, 'patient_identity_id' => $patient->id, 'status' => 'active', 'alerts_summary' => [], 'marketing_opt_in' => true]);

        foreach (['birthday_greeting', 'recall'] as $purpose) {
            MarketingConsent::create([
                'organization_id' => $organization->id, 'patient_identity_id' => $patient->id, 'purpose' => $purpose,
                'source' => 'in_practice', 'notice_version' => 'x', 'granted_at' => now(),
            ]);
        }

        $url = MarketingOptOutLink::url($organization->id, $patient->id);
        $this->asRestricted();
        $this->post($url)->assertOk();

        $this->asOwner();
        $this->assertSame(0, DB::table('marketing_consents')->where('patient_identity_id', $patient->id)->whereNull('revoked_at')->count());
        $this->assertSame(2, DB::table('marketing_consents')->where('patient_identity_id', $patient->id)->whereNotNull('revoked_at')->count());
        $this->assertFalse((bool) DB::table('organization_patient_records')->where('patient_identity_id', $patient->id)->value('marketing_opt_in'));
    }

    public function test_client_account_deletion_runs_under_restricted_role_across_businesses(): void
    {
        $user = User::create(['email' => 'rls-klijent-'.Str::random(6).'@test.test', 'password_hash' => Hash::make('lozinka123'), 'locale' => 'bs']);
        $identity = PatientIdentity::create(['user_id' => $user->id]);
        $orgs = [$this->makeOrganization(), $this->makeOrganization()];

        foreach ($orgs as $organization) {
            OrganizationPatientRecord::create(['organization_id' => $organization->id, 'patient_identity_id' => $identity->id, 'status' => 'active', 'alerts_summary' => [], 'marketing_opt_in' => true]);
            ClientNote::create(['organization_id' => $organization->id, 'patient_identity_id' => $identity->id, 'body_enc' => 'x']);
            MarketingConsent::create([
                'organization_id' => $organization->id, 'patient_identity_id' => $identity->id, 'purpose' => 'recall',
                'source' => 'in_practice', 'notice_version' => 'x', 'granted_at' => now(),
            ]);
        }

        $request = AccountDeletionRequest::query()->create([
            'user_id' => $user->id, 'kind' => AccountDeletionRequest::KIND_CLIENT, 'source' => 'public_page',
            'status' => AccountDeletionRequest::AWAITING, 'email_hash' => AccountDeletionService::emailHash((string) $user->email), 'requested_at' => now(),
        ]);

        $this->asRestricted();
        $this->post(URL::temporarySignedRoute('account-deletion.confirm', now()->addMinutes(30), ['deletionRequest' => $request->id]))->assertOk();

        $this->travel(AccountDeletionService::graceDays() + 1)->days();
        $this->asRestricted();
        $this->artisanCommand('accounts:process-deletions')->assertSuccessful();

        $this->asOwner();
        $this->assertNull($user->refresh()->email);
        $this->assertSame(0, DB::table('client_notes')->where('patient_identity_id', $identity->id)->count(), 'bilješke obrisane u OBA biznisa');
        $this->assertSame(0, DB::table('marketing_consents')->where('patient_identity_id', $identity->id)->whereNull('revoked_at')->count());
        $this->assertSame(0, DB::table('organization_patient_records')->where('patient_identity_id', $identity->id)->where('marketing_opt_in', true)->count());
        $this->assertSame(AccountDeletionRequest::COMPLETED, $request->fresh()?->status);
    }

    public function test_sole_owner_deletion_closes_business_under_restricted_role(): void
    {
        $organization = $this->makeOrganization();
        Location::create(['organization_id' => $organization->id, 'name' => 'Glavna', 'public_listed' => true]);
        $owner = User::create(['email' => 'rls-vlasnik-'.Str::random(6).'@test.test', 'password_hash' => Hash::make('lozinka123'), 'locale' => 'bs']);
        OrganizationMembership::create(['organization_id' => $organization->id, 'user_id' => $owner->id, 'role' => 'owner_admin', 'active_from' => now()->subDay()->toDateString()]);
        $request = AccountDeletionRequest::query()->create([
            'user_id' => $owner->id, 'kind' => AccountDeletionRequest::KIND_OWNER, 'source' => 'public_page',
            'status' => AccountDeletionRequest::AWAITING, 'email_hash' => AccountDeletionService::emailHash((string) $owner->email), 'requested_at' => now(),
        ]);

        $this->asRestricted();
        $this->post(URL::temporarySignedRoute('account-deletion.confirm', now()->addMinutes(30), ['deletionRequest' => $request->id]))->assertOk();
        $this->travel(AccountDeletionService::graceDays() + 1)->days();
        $this->asRestricted();
        $this->artisanCommand('accounts:process-deletions')->assertSuccessful();

        $this->asOwner();
        $this->assertSame('closed', Organization::query()->whereKey($organization->id)->value('status'));
        $this->assertSame(0, DB::table('locations')->where('organization_id', $organization->id)->where('public_listed', true)->count());
    }

    public function test_api_key_authenticates_and_is_tenant_scoped_under_restricted_role(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $issued = app(ApiKeyService::class)->issue('Sajt', [ApiKeyService::SCOPE_LOCATIONS], null);
        $other = $this->makeBookablePractice();
        $this->actAs($other);
        $foreign = app(ApiKeyService::class)->issue('Tuđi', [ApiKeyService::SCOPE_LOCATIONS], null);
        app(TenantContext::class)->forget();

        $this->asRestricted();
        $response = $this->withHeader('Authorization', 'Bearer '.$issued['secret'])->getJson('/integration/locations')->assertOk();
        $response->assertJsonCount(1, 'data');
        $this->assertSame($practice['location']->id, $response->json('data.0.id'));

        // Ključ jednog biznisa sa tuđim organization_id u ključu ne otvara ništa: isti 401.
        $this->asRestricted();
        [, , $keyId, $secret] = explode('.', $issued['secret']);
        $forged = 'ntk.'.$other['organization']->id.'.'.$keyId.'.'.$secret;
        $this->withHeader('Authorization', 'Bearer '.$forged)->getJson('/integration/locations')->assertUnauthorized();

        $this->asRestricted();
        $this->assertSame(0, count(DB::select('SELECT id FROM api_keys')), 'bez konteksta biznisa ključevi se ne vide');
        $this->assertNotNull($foreign['key']->id);
    }
}
