<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Integration\ApiKeyService;
use App\Domain\Notifications\Marketing\MarketingOptOutLink;
use App\Domain\Privacy\AccountAnonymizer;
use App\Domain\Privacy\AccountDeletionService;
use App\Models\AccountDeletionRequest;
use App\Models\Appointment;
use App\Models\ClientNote;
use App\Models\Location;
use App\Models\MarketingConsent;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PatientIntake;
use App\Models\PracticeRelationship;
use App\Models\Review;
use App\Models\User;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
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

    public function test_account_deletion_anonymizes_messages_reviews_and_intakes_instead_of_deleting_them(): void
    {
        $user = User::create(['email' => 'rls-tekst-'.Str::random(6).'@test.test', 'password_hash' => Hash::make('lozinka123'), 'locale' => 'bs']);
        $identity = PatientIdentity::create(['user_id' => $user->id]);
        $bystander = PatientIdentity::create([]);
        $factory = new TenantOwnedRowFactory;
        $ids = [];

        foreach ([$this->makeOrganization(), $this->makeOrganization()] as $organization) {
            $locationId = $factory->create(Location::class, $organization->id)->getKey();
            $this->assertIsString($locationId);

            foreach ([['mine', $identity], ['other', $bystander]] as [$who, $patient]) {
                $appointment = Appointment::create([
                    'organization_id' => $organization->id, 'location_id' => $locationId, 'patient_identity_id' => $patient->id,
                    'slot' => new TimeRange(CarbonImmutable::now()->subDays(3), CarbonImmutable::now()->subDays(3)->addHour()), 'status' => 'completed',
                ]);
                $thread = MessageThread::create(['organization_id' => $organization->id, 'patient_identity_id' => $patient->id, 'subject' => 'Tajna tema '.$who, 'status' => 'open']);
                $message = Message::create(['organization_id' => $organization->id, 'thread_id' => $thread->id, 'direction' => 'in', 'body_enc' => EncryptedBinary::encrypt('Tajni tekst '.$who)]);
                $reply = Message::create(['organization_id' => $organization->id, 'thread_id' => $thread->id, 'direction' => 'out', 'body_enc' => EncryptedBinary::encrypt('Odgovor '.$who)]);
                $review = Review::create(['organization_id' => $organization->id, 'patient_identity_id' => $patient->id, 'appointment_id' => $appointment->id, 'rating' => 4, 'comment' => 'Komentar '.$who, 'verified_visit' => true, 'status' => 'published', 'business_reply' => 'Hvala']);
                $intake = PatientIntake::create(['organization_id' => $organization->id, 'location_id' => $locationId, 'legal_name_enc' => EncryptedBinary::encrypt('Ime '.$who), 'date_of_birth_enc' => EncryptedBinary::encrypt('1990-01-01'), 'contact_enc' => EncryptedBinary::encrypt('061'), 'questionnaire_enc' => EncryptedBinary::encrypt('{"q":1}'), 'patient_identity_id' => $patient->id]);
                $ids[] = [$who, $thread->id, $message->id, $reply->id, $review->id, $intake->id];
            }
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

        foreach ($ids as [$who, $thread, $message, $reply, $review, $intake]) {
            // Redovi ostaju (nista se ne brise); mijenja se samo sadrzaj, i samo za anonimizovanog klijenta.
            $this->assertNotNull(DB::table('message_threads')->where('id', $thread)->first());
            $this->assertNotNull(DB::table('messages')->where('id', $message)->first());
            $this->assertNotNull(DB::table('reviews')->where('id', $review)->first());
            $this->assertNotNull(DB::table('patient_intakes')->where('id', $intake)->first());
            $subject = DB::table('message_threads')->where('id', $thread)->value('subject');
            $comment = DB::table('reviews')->where('id', $review)->value('comment');
            $inbound = EncryptedBinary::decrypt(DB::table('messages')->where('id', $message)->value('body_enc'));
            $outbound = EncryptedBinary::decrypt(DB::table('messages')->where('id', $reply)->value('body_enc'));
            $intakeRow = DB::table('patient_intakes')->where('id', $intake)->first();
            $this->assertNotNull($intakeRow);

            if ($who === 'mine') {
                $this->assertNull($subject);
                $this->assertNull($comment);
                $this->assertSame(AccountAnonymizer::REMOVED_TEXT, $inbound);
                $this->assertSame(AccountAnonymizer::REMOVED_TEXT, $outbound);
                $this->assertSame(AccountAnonymizer::REMOVED_TEXT, EncryptedBinary::decrypt($intakeRow->legal_name_enc));
                $this->assertNull($intakeRow->contact_enc);
                $this->assertNull($intakeRow->date_of_birth_enc);
                $this->assertNull($intakeRow->questionnaire_enc);
                $this->assertSame(4, (int) DB::table('reviews')->where('id', $review)->value('rating'), 'ocjena ostaje');
                $this->assertSame('Hvala', DB::table('reviews')->where('id', $review)->value('business_reply'));
            } else {
                $this->assertSame('Tajna tema other', $subject);
                $this->assertSame('Komentar other', $comment);
                $this->assertSame('Tajni tekst other', $inbound);
                $this->assertSame('Ime other', EncryptedBinary::decrypt($intakeRow->legal_name_enc));
            }
        }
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
