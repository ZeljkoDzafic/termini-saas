<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Privacy\AccountDeletionService;
use App\Livewire\Patient\PatientPortal;
use App\Mail\AccountDeletionMail;
use App\Models\AccessAuditLog;
use App\Models\AccountDeletionRequest;
use App\Models\Appointment;
use App\Models\ClientNote;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientChannelIdentity;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Brisanje naloga: javni zahtjev (isti odgovor za svaku adresu), potpisan jednokratan link koji
 * izvrsava tek POST, grace period, anonimizacija i blokade (nadolazeci termini, pretplata).
 */
final class AccountDeletionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_public_request_gives_identical_response_for_known_and_unknown_address(): void
    {
        [$user] = $this->client();

        $known = $this->post(route('account-deletion.request'), ['email' => $user->email]);
        $unknown = $this->post(route('account-deletion.request'), ['email' => 'nepoznat-'.Str::random(6).'@test.test']);

        $known->assertRedirect(route('account-deletion.form'));
        $unknown->assertRedirect(route('account-deletion.form'));
        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());

        Mail::assertQueued(AccountDeletionMail::class, 1);
        $this->assertSame(1, AccountDeletionRequest::query()->count());
        $this->assertSame(
            $this->get(route('account-deletion.form'))->assertSee(__('privacy.sent_body'))->getContent() !== '',
            true,
        );
    }

    public function test_get_on_signed_link_changes_nothing_and_post_schedules_exactly_once(): void
    {
        [$user] = $this->client();
        $request = $this->awaiting($user);
        $url = $this->confirmUrl($request);

        $this->get($url)->assertOk()->assertSee(__('privacy.confirm_submit'));
        $this->assertSame(AccountDeletionRequest::AWAITING, $request->fresh()?->status);

        $this->post($url)->assertOk()->assertSee(__('privacy.scheduled_title'));
        $fresh = $request->fresh();
        $this->assertSame(AccountDeletionRequest::SCHEDULED, $fresh?->status);
        $this->assertNotNull($fresh?->scheduled_for);
        Mail::assertQueued(AccountDeletionMail::class, fn (AccountDeletionMail $m): bool => $m->stage === AccountDeletionMail::SCHEDULED);

        // Drugi POST istim linkom je nevazeci (jednokratno).
        $this->post($url)->assertOk()->assertSee(__('privacy.invalid_title'));
        $this->assertSame(1, AccountDeletionRequest::query()->where('user_id', $user->id)->count());
    }

    public function test_link_requires_valid_unexpired_signature(): void
    {
        [$user] = $this->client();
        $request = $this->awaiting($user);

        $this->get(route('account-deletion.confirm', ['deletionRequest' => $request->id]))->assertForbidden();
        $this->post(route('account-deletion.confirm.store', ['deletionRequest' => $request->id]))->assertForbidden();

        $expired = URL::temporarySignedRoute('account-deletion.confirm.store', now()->subMinute(), ['deletionRequest' => $request->id]);
        $this->post($expired)->assertForbidden();
        $this->assertSame(AccountDeletionRequest::AWAITING, $request->fresh()?->status);
    }

    public function test_new_request_supersedes_older_link(): void
    {
        [$user] = $this->client();
        $service = app(AccountDeletionService::class);

        $service->requestByEmail((string) $user->email);
        $first = AccountDeletionRequest::query()->where('user_id', $user->id)->firstOrFail();
        $service->requestByEmail((string) $user->email);

        $this->assertSame(AccountDeletionRequest::CANCELLED, $first->fresh()?->status);
        $this->post(URL::temporarySignedRoute('account-deletion.confirm.store', now()->addMinutes(5), ['deletionRequest' => $first->id]))
            ->assertOk()->assertSee(__('privacy.invalid_title'));
    }

    public function test_cancel_link_keeps_the_account(): void
    {
        [$user] = $this->client();
        $request = $this->awaiting($user);
        $this->post($this->confirmUrl($request))->assertOk();

        $cancelUrl = URL::temporarySignedRoute('account-deletion.cancel.store', now()->addDay(), ['deletionRequest' => $request->id]);
        $this->post($cancelUrl)->assertOk()->assertSee(__('privacy.cancelled_title'));
        $this->assertSame(AccountDeletionRequest::CANCELLED, $request->fresh()?->status);

        $this->artisanCommand('accounts:process-deletions')->assertSuccessful();
        $this->assertNotNull($user->fresh()?->email);
    }

    public function test_anonymization_runs_only_after_grace_period_and_scrubs_personal_data(): void
    {
        [$user, $identity] = $this->client();
        $organization = $this->organization();
        $record = OrganizationPatientRecord::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $identity->id,
            'status' => 'active',
            'alerts_summary' => [],
            'marketing_opt_in' => true,
        ]);
        ClientNote::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $identity->id,
            'body_enc' => 'x',
        ]);
        PatientChannelIdentity::create([
            'patient_identity_id' => $identity->id,
            'channel' => 'telegram',
            'identifier_enc' => EncryptedBinary::encrypt('tg-1'),
            'identifier_hash' => hash('sha256', Str::random(8)),
        ]);
        $past = $this->appointment($organization, $identity, -3);
        DB::table('marketing_consents')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'patient_identity_id' => $identity->id,
            'purpose' => 'recall', 'source' => 'in_practice', 'notice_version' => 'recall-v1', 'granted_at' => now(),
        ]);

        $request = $this->awaiting($user);
        $this->post($this->confirmUrl($request))->assertOk();

        // Prije isteka grace perioda ne dira se nista.
        $this->artisanCommand('accounts:process-deletions')->assertSuccessful();
        $this->assertNotNull($user->fresh()?->email);

        $this->travel(AccountDeletionService::graceDays() + 1)->days();
        $this->artisanCommand('accounts:process-deletions')->assertSuccessful();

        $freshUser = $user->fresh();
        $this->assertNull($freshUser?->email);
        $this->assertNull($freshUser?->phone);
        $this->assertFalse(Hash::check('lozinka123', (string) $freshUser?->password_hash));

        $freshIdentity = $identity->fresh();
        $this->assertNull($freshIdentity?->user_id);
        $this->assertNull($freshIdentity?->legal_name_enc);
        $this->assertNull($freshIdentity?->contact_enc);
        $this->assertSame(0, PatientChannelIdentity::query()->where('patient_identity_id', $identity->id)->count());
        $this->assertSame(0, DB::table('client_notes')->where('patient_identity_id', $identity->id)->count());
        $this->assertFalse((bool) $record->fresh()?->marketing_opt_in);
        $this->assertSame(0, DB::table('marketing_consents')->where('patient_identity_id', $identity->id)->whereNull('revoked_at')->count());

        // Termini (poslovni zapis biznisa) ostaju.
        $this->assertNotNull(DB::table('appointments')->where('id', $past->id)->first());
        $this->assertSame(AccountDeletionRequest::COMPLETED, $request->fresh()?->status);

        $audit = AccessAuditLog::query()->where('action', 'account.deletion.completed')->latest('occurred_at')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString((string) $request->email_hash, json_encode($audit->context, JSON_THROW_ON_ERROR) ?: '');
    }

    public function test_client_with_upcoming_appointment_is_blocked_and_nothing_is_scheduled(): void
    {
        [$user, $identity] = $this->client();
        $this->appointment($this->organization(), $identity, 3);

        $request = $this->awaiting($user);
        $this->post($this->confirmUrl($request))->assertOk()->assertSee(__('privacy.blocked_upcoming_appointments'));

        $fresh = $request->fresh();
        $this->assertSame(AccountDeletionRequest::BLOCKED, $fresh?->status);
        $this->assertSame('upcoming_appointments', $fresh?->blocked_reason);
        $this->assertNotNull($user->fresh()?->email);
    }

    public function test_appointment_created_during_grace_period_blocks_execution(): void
    {
        [$user, $identity] = $this->client();
        $request = $this->awaiting($user);
        $this->post($this->confirmUrl($request))->assertOk();

        $this->appointment($this->organization(), $identity, 2);
        $this->travel(AccountDeletionService::graceDays() + 1)->days();
        $this->artisanCommand('accounts:process-deletions')->assertSuccessful();

        $this->assertSame(AccountDeletionRequest::BLOCKED, $request->fresh()?->status);
        $this->assertNotNull($user->fresh()?->email);
    }

    public function test_sole_owner_deletion_closes_business_and_ends_membership(): void
    {
        [$owner, $organization] = $this->owner();
        DB::table('locations')->where('organization_id', $organization->id)->update(['public_listed' => true]);

        $request = $this->awaiting($owner, AccountDeletionRequest::KIND_OWNER);
        $this->post($this->confirmUrl($request))->assertOk()->assertSee(__('privacy.scheduled_title'));

        $this->travel(AccountDeletionService::graceDays() + 1)->days();
        $this->artisanCommand('accounts:process-deletions')->assertSuccessful();

        $this->assertNull($owner->fresh()?->email);
        $this->assertSame('closed', Organization::query()->whereKey($organization->id)->value('status'));
        $this->assertFalse((bool) DB::table('locations')->where('organization_id', $organization->id)->value('public_listed'));
        $membership = OrganizationMembership::query()->where('user_id', $owner->id)->firstOrFail();
        $this->assertNotNull($membership->active_until);
    }

    public function test_owner_with_co_owner_does_not_close_business(): void
    {
        [$owner, $organization] = $this->owner();
        $this->makeOwner($organization);

        $request = $this->awaiting($owner, AccountDeletionRequest::KIND_OWNER);
        $this->post($this->confirmUrl($request))->assertOk();
        $this->travel(AccountDeletionService::graceDays() + 1)->days();
        $this->artisanCommand('accounts:process-deletions')->assertSuccessful();

        $this->assertNotSame('closed', Organization::query()->whereKey($organization->id)->value('status'));
        $this->assertNull($owner->fresh()?->email);
    }

    public function test_sole_owner_with_upcoming_appointments_or_paid_subscription_is_blocked(): void
    {
        [$owner, $organization] = $this->owner();
        $client = PatientIdentity::create([]);
        $this->appointment($organization, $client, 2);

        $first = $this->awaiting($owner, AccountDeletionRequest::KIND_OWNER);
        $this->post($this->confirmUrl($first))->assertOk()->assertSee(__('privacy.blocked_upcoming_appointments'));

        DB::table('appointments')->where('organization_id', $organization->id)->delete();
        DB::table('subscriptions')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'plan_code' => 'basic',
            'status' => 'active', 'provider' => 'stripe', 'provider_reference' => 'sub_'.Str::random(8),
        ]);

        $second = $this->awaiting($owner, AccountDeletionRequest::KIND_OWNER);
        $this->post($this->confirmUrl($second))->assertOk()->assertSee(__('privacy.blocked_active_subscription'));
        $this->assertNotNull($owner->fresh()?->email);
    }

    public function test_platform_admin_cannot_request_deletion_by_email(): void
    {
        $admin = User::create(['email' => 'admin-'.Str::random(6).'@test.test', 'password_hash' => Hash::make('x'), 'is_platform_admin' => true]);

        app(AccountDeletionService::class)->requestByEmail((string) $admin->email);

        Mail::assertNothingQueued();
        $this->assertSame(0, AccountDeletionRequest::query()->count());
    }

    public function test_portal_requires_exact_phrase_then_schedules_and_can_cancel(): void
    {
        [$user] = $this->client();
        $this->actingAs($user);

        /** @var Testable $component */
        $component = Livewire::test(PatientPortal::class);
        $component->call('setTab', 'privacy');
        $component->set('deleteConfirmation', 'ne');
        $component->call('requestDeletion');
        $this->assertSame(0, AccountDeletionRequest::query()->count());

        $component->set('deleteConfirmation', AccountDeletionService::CONFIRMATION_PHRASE);
        $component->call('requestDeletion');
        $this->assertSame(AccountDeletionRequest::SCHEDULED, AccountDeletionRequest::query()->where('user_id', $user->id)->value('status'));

        $component->call('cancelDeletion');
        $this->assertSame(AccountDeletionRequest::CANCELLED, AccountDeletionRequest::query()->where('user_id', $user->id)->value('status'));
    }

    /**
     * @return array{0: User, 1: PatientIdentity}
     */
    private function client(): array
    {
        $user = User::create(['email' => 'klijent-'.Str::random(8).'@test.test', 'phone' => '+38761000000', 'password_hash' => Hash::make('lozinka123'), 'locale' => 'bs']);
        $identity = PatientIdentity::create([
            'user_id' => $user->id,
            'legal_name_enc' => EncryptedBinary::encrypt('Test Klijent'),
            'contact_enc' => EncryptedBinary::encrypt('+38761000000'),
        ]);

        return [$user, $identity];
    }

    /**
     * @return array{0: User, 1: Organization}
     */
    private function owner(): array
    {
        $organization = $this->organization();

        return [$this->makeOwner($organization), $organization];
    }

    private function makeOwner(Organization $organization): User
    {
        $user = User::create(['email' => 'vlasnik-'.Str::random(8).'@test.test', 'password_hash' => Hash::make('lozinka123'), 'locale' => 'bs']);
        OrganizationMembership::create(['organization_id' => $organization->id, 'user_id' => $user->id, 'role' => 'owner_admin']);

        return $user;
    }

    private function organization(): Organization
    {
        $organization = Organization::create(['legal_name' => 'Salon '.Str::random(6), 'public_name' => 'Salon', 'country_code' => 'BA']);
        Location::create(['organization_id' => $organization->id, 'name' => 'Glavna']);

        return $organization;
    }

    private function appointment(Organization $organization, PatientIdentity $identity, int $days): Appointment
    {
        $start = CarbonImmutable::now()->addDays($days);
        $location = Location::withoutTenantScope()->where('organization_id', $organization->id)->firstOrFail();

        return Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'patient_identity_id' => $identity->id,
            'slot' => new TimeRange($start, $start->addHour()),
            'status' => $days >= 0 ? 'confirmed' : 'completed',
        ]);
    }

    private function awaiting(User $user, string $kind = AccountDeletionRequest::KIND_CLIENT): AccountDeletionRequest
    {
        return AccountDeletionRequest::query()->create([
            'user_id' => $user->id,
            'kind' => $kind,
            'source' => 'public_page',
            'status' => AccountDeletionRequest::AWAITING,
            'email_hash' => AccountDeletionService::emailHash((string) $user->email),
            'requested_at' => now(),
        ]);
    }

    private function confirmUrl(AccountDeletionRequest $request): string
    {
        return URL::temporarySignedRoute('account-deletion.confirm', now()->addMinutes(30), ['deletionRequest' => $request->id]);
    }
}
