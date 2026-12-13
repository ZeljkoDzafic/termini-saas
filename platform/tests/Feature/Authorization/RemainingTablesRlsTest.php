<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Domain\Billing\Gateway\GatewayCallbackResult;
use App\Domain\Billing\Gateway\OnlinePaymentService;
use App\Domain\Billing\Gateway\SettlementOutcome;
use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Consent\ShareableOrganizations;
use App\Domain\Directory\LandingShowcase;
use App\Domain\Identity\PatientApiTokenService;
use App\Domain\Notifications\DeliveryReceiptRecorder;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Enums\NotificationChannel;
use App\Listeners\SelectActiveOrganizationOnLogin;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\Payment;
use App\Models\PracticeRelationship;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\ProviderLicense;
use App\Models\User;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Tabele iz migracije 000307 pod PRODUKCIJSKOM DB ulogom (ne-superuser, NOBYPASSRLS): provider_engagements, practice_relationships, invoices, payments,
 * organization_memberships i notification_log. Bez konteksta nema redova, biznis A ne vidi B, platforma vidi sve, a kontrolisani izuzeci (javna lokacija,
 * vlastiti klijentski redovi, vlastita clanstva, webhook uplate, izvjestaj o dostavi, istek licenci) rade bez HTTP konteksta biznisa i otkrivaju samo ono sto je dozvoljeno.
 * Nije zamjena za provjeru na stagingu sa stvarnom ulogom.
 */
final class RemainingTablesRlsTest extends TestCase
{
    use DatabaseTransactions;
    use RestrictedDatabaseRole;

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    public static function tables(): array
    {
        return [
            'provider_engagements' => [ProviderEngagement::class, 'provider_engagements'],
            'practice_relationships' => [PracticeRelationship::class, 'practice_relationships'],
            'invoices' => [Invoice::class, 'invoices'],
            'payments' => [Payment::class, 'payments'],
            'organization_memberships' => [OrganizationMembership::class, 'organization_memberships'],
            'notification_log' => [NotificationLog::class, 'notification_log'],
        ];
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tables')]
    public function test_tenant_context_platform_admin_and_fail_closed(string $model, string $table): void
    {
        $this->prepareRestrictedRole();
        $factory = new TenantOwnedRowFactory;
        $a = $this->organization();
        $b = $this->organization();
        $rowA = $factory->create($model, $a->id)->getKey();
        $rowB = $factory->create($model, $b->id)->getKey();
        assert(is_string($rowA) && is_string($rowB));

        $this->asRestricted();
        $this->assertSame([], $this->ids($table, [$rowA, $rowB]), 'bez konteksta nema redova');

        /** @var list<string> $seenByA */
        $seenByA = RunsInTenant::run($a->id, fn (): array => $this->ids($table, [$rowA, $rowB]));
        $this->assertSame([$rowA], $seenByA);

        /** @var list<string> $seenByB */
        $seenByB = RunsInTenant::run($b->id, fn (): array => $this->ids($table, [$rowA, $rowB]));
        $this->assertSame([$rowB], $seenByB);

        /** @var list<string> $seenByPlatform */
        $seenByPlatform = CrossTenantAccess::asPlatformAdmin(fn (): array => $this->ids($table, [$rowA, $rowB]));
        sort($seenByPlatform);
        $expected = [$rowA, $rowB];
        sort($expected);
        $this->assertSame($expected, $seenByPlatform);

        $this->asRestricted();
        $this->assertSame(0, RunsInTenant::run($a->id, fn (): int => DB::table($table)->where('id', $rowB)->delete()), 'biznis A ne moze brisati red biznisa B');
    }

    public function test_engagements_are_publicly_visible_only_for_a_listed_location(): void
    {
        $this->prepareRestrictedRole();
        $org = $this->organization();
        $factory = new TenantOwnedRowFactory;
        $engagement = $factory->create(ProviderEngagement::class, $org->id);
        $location = $factory->create(Location::class, $org->id);
        assert($engagement instanceof ProviderEngagement && $location instanceof Location);
        DB::table('provider_engagements')->where('id', $engagement->id)->update(['location_id' => $location->id]);
        DB::table('locations')->where('id', $location->id)->update(['public_listed' => false]);

        $this->asRestricted();
        $this->assertSame(0, DB::table('provider_engagements')->where('id', $engagement->id)->count(), 'neobjavljena lokacija: angazman se ne vidi');

        $this->asOwner();
        DB::table('locations')->where('id', $location->id)->update(['public_listed' => true]);

        $this->asRestricted();
        $this->assertSame(1, DB::table('provider_engagements')->where('id', $engagement->id)->count(), 'objavljena lokacija: imenik vidi ko radi na njoj');
        $this->assertSame(0, DB::table('provider_engagements')->where('id', $engagement->id)->update(['booking_enabled' => false]), 'javno citanje ne daje pravo pisanja');
        $this->assertSame(0, DB::table('provider_engagements')->where('id', $engagement->id)->delete());
    }

    public function test_client_sees_only_own_relationships_invoices_and_payments(): void
    {
        $this->prepareRestrictedRole();
        $a = $this->organization();
        $b = $this->organization();
        $patientA = PatientIdentity::create([]);
        $patientB = PatientIdentity::create([]);
        $relA = PracticeRelationship::create(['organization_id' => $a->id, 'patient_identity_id' => $patientA->id, 'status' => 'active']);
        $relB = PracticeRelationship::create(['organization_id' => $b->id, 'patient_identity_id' => $patientB->id, 'status' => 'active']);
        $invoiceA = Invoice::create(['organization_id' => $a->id, 'patient_identity_id' => $patientA->id]);
        $invoiceB = Invoice::create(['organization_id' => $b->id, 'patient_identity_id' => $patientB->id]);
        $paymentA = Payment::create(['organization_id' => $a->id, 'invoice_id' => $invoiceA->id, 'amount' => 10, 'method' => 'cash']);
        $paymentB = Payment::create(['organization_id' => $b->id, 'invoice_id' => $invoiceB->id, 'amount' => 10, 'method' => 'cash']);
        DB::table('organizations')->whereIn('id', [$a->id, $b->id])->update(['status' => 'active']);

        $this->asRestricted();
        $this->assertSame(0, DB::table('invoices')->whereIn('id', [$invoiceA->id, $invoiceB->id])->count(), 'bez konteksta klijent ne vidi nista');

        $seen = CrossTenantAccess::forPatient($patientA->id, fn (): array => [
            $this->ids('practice_relationships', [$relA->id, $relB->id]),
            $this->ids('invoices', [$invoiceA->id, $invoiceB->id]),
            $this->ids('payments', [$paymentA->id, $paymentB->id]),
        ]);
        $this->assertSame([[$relA->id], [$invoiceA->id], [$paymentA->id]], $seen);

        $this->asRestricted();
        $written = CrossTenantAccess::forPatient($patientA->id, fn (): array => [
            DB::table('invoices')->where('id', $invoiceA->id)->update(['status' => 'paid']),
            DB::table('payments')->where('id', $paymentA->id)->update(['status' => 'completed']),
            DB::table('practice_relationships')->where('id', $relA->id)->update(['status' => 'revoked']),
        ]);
        $this->assertSame([0, 0, 0], $written, 'klijent ima samo pravo citanja');

        $this->asRestricted();
        $this->assertSame([$a->id], array_keys(CrossTenantAccess::forPatient($patientA->id, fn (): array => array_intersect_key(app(ShareableOrganizations::class)->forPatient($patientA->id), [$a->id => 1, $b->id => 1]))));
    }

    public function test_user_sees_only_own_memberships_and_membership_checks_work_before_business_context(): void
    {
        $this->prepareRestrictedRole();
        $a = $this->organization();
        $b = $this->organization();
        $user = User::create(['email' => 'rls-u-'.Str::uuid().'@example.test']);
        $other = User::create(['email' => 'rls-o-'.Str::uuid().'@example.test']);
        $own = OrganizationMembership::create(['organization_id' => $a->id, 'user_id' => $user->id, 'role' => 'owner_admin', 'active_from' => CarbonImmutable::now()->subDay()->toDateString()]);
        $foreign = OrganizationMembership::create(['organization_id' => $a->id, 'user_id' => $other->id, 'role' => 'reception', 'active_from' => CarbonImmutable::now()->subDay()->toDateString()]);

        $this->asRestricted();
        $this->assertSame(0, DB::table('organization_memberships')->count(), 'bez konteksta nema clanstava');

        $checker = app(TenantMembershipChecker::class);
        $this->assertTrue($checker->hasActiveMembership($user, $a->id), 'korisnik prije konteksta biznisa vidi vlastito clanstvo');
        $this->assertFalse($checker->hasActiveMembership($user, $b->id));
        $this->assertTrue($checker->hasActiveMembership($other, $a->id));

        $this->asRestricted();
        /** @var list<string> $ids */
        $ids = CrossTenantAccess::forUser($user->id, fn (): array => $this->ids('organization_memberships', [$own->id, $foreign->id]));
        $this->assertSame([$own->id], $ids, 'korisnik ne vidi clanstva drugih korisnika ni u istom biznisu');

        $this->asRestricted();
        $this->assertSame(0, CrossTenantAccess::forUser($user->id, fn (): int => DB::table('organization_memberships')->where('id', $own->id)->update(['role' => 'reception'])), 'nema upisa bez konteksta biznisa');

        // Prijava bira prvi biznis bez konteksta.
        $this->asRestricted();
        (new SelectActiveOrganizationOnLogin)->handle(new Login('web', $user, false));
        $this->assertSame($a->id, session('active_organization_id'));
    }

    public function test_payment_webhook_settles_by_reference_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $a = $this->organization();
        $b = $this->organization();
        $factory = new TenantOwnedRowFactory;
        $paymentA = $factory->create(Payment::class, $a->id);
        $paymentB = $factory->create(Payment::class, $b->id);
        assert($paymentA instanceof Payment && $paymentB instanceof Payment);
        $reference = (string) Str::uuid();
        DB::table('payments')->where('id', $paymentA->id)->update(['provider_reference' => $reference, 'amount' => '42.00', 'status' => 'pending']);
        DB::table('payments')->where('id', $paymentB->id)->update(['provider_reference' => (string) Str::uuid(), 'status' => 'pending']);

        $this->asRestricted();
        $outcome = app(OnlinePaymentService::class)->settle(GatewayCallbackResult::approved('monri', $reference, '42.00', 'BAM'));
        $this->assertSame(SettlementOutcome::Completed, $outcome);
        $this->assertSame(SettlementOutcome::AlreadyCompleted, app(OnlinePaymentService::class)->settle(GatewayCallbackResult::approved('monri', $reference, '42.00', 'BAM')));
        $this->assertSame(SettlementOutcome::UnknownReference, app(OnlinePaymentService::class)->settle(GatewayCallbackResult::approved('monri', (string) Str::uuid(), '42.00', 'BAM')));

        $this->asOwner();
        $this->assertSame('completed', DB::table('payments')->where('id', $paymentA->id)->value('status'));
        $this->assertSame('pending', DB::table('payments')->where('id', $paymentB->id)->value('status'), 'tudja uplata se ne dira');
    }

    public function test_delivery_receipt_is_recorded_without_a_business_context(): void
    {
        $this->prepareRestrictedRole();
        $a = $this->organization();
        $messageId = 'dlr-'.Str::uuid();
        $log = NotificationLog::create([
            'organization_id' => $a->id,
            'channel' => NotificationChannel::Sms,
            'template_key' => 'appointment_reminder',
            'status' => 'sent',
            'provider_message_id' => $messageId,
        ]);

        $this->asRestricted();
        $this->assertTrue(app(DeliveryReceiptRecorder::class)->record($messageId, DeliveryReceiptRecorder::DELIVERED));
        $this->assertFalse(app(DeliveryReceiptRecorder::class)->record('nepoznat-'.Str::uuid(), DeliveryReceiptRecorder::DELIVERED));

        $this->asOwner();
        $row = DB::table('notification_log')->where('id', $log->id)->first();
        assert($row !== null);
        $this->assertSame('delivered', $row->status);
        $this->assertNotNull($row->delivered_at);
    }

    public function test_license_expiry_notifications_run_as_the_system_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $a = $this->organization();
        $b = $this->organization();
        $factory = new TenantOwnedRowFactory;
        $engagementA = $factory->create(ProviderEngagement::class, $a->id);
        $factory->create(ProviderEngagement::class, $b->id);
        assert($engagementA instanceof ProviderEngagement);
        $provider = Provider::query()->findOrFail($engagementA->provider_id);
        ProviderLicense::create([
            'provider_id' => $provider->id,
            'license_type' => 'dental',
            'license_number_enc' => 'enc',
            'license_number_hash' => 'hash-'.Str::random(12),
            'country_code' => 'BA',
            'regulator_name' => 'Komora',
            'status' => 'verified',
            'expires_on' => CarbonImmutable::now()->addDays(10),
        ]);

        $this->asRestricted();
        $this->artisanCommand('licenses:notify-expiring')->assertExitCode(0);
        $this->artisanCommand('licenses:notify-expiring')->assertExitCode(0);

        $this->asOwner();
        $this->assertSame(1, DB::table('notification_log')->where('organization_id', $a->id)->where('template_key', 'license_expiry_warning')->count(), 'jedan red, dedup radi u kontekstu biznisa');
        $this->assertSame(0, DB::table('notification_log')->where('organization_id', $b->id)->where('template_key', 'license_expiry_warning')->count());
    }

    public function test_plan_usage_counts_staff_and_messages_in_business_context_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $a = $this->organization();
        $factory = new TenantOwnedRowFactory;
        $engagement = $factory->create(ProviderEngagement::class, $a->id);
        assert($engagement instanceof ProviderEngagement);
        NotificationLog::create(['organization_id' => $a->id, 'channel' => NotificationChannel::Sms, 'template_key' => 'appointment_reminder', 'status' => 'sent']);

        $this->asRestricted();
        $entitlements = app(EntitlementService::class);
        $this->assertTrue($entitlements->providerIsCounted($a->id, $engagement->provider_id), 'angazman se vidi u kontekstu biznisa');
        $this->assertFalse($entitlements->providerIsCounted($this->organization()->id, $engagement->provider_id));
    }

    public function test_directory_profile_and_landing_see_engagements_of_a_listed_location_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $org = $this->organization();
        $factory = new TenantOwnedRowFactory;
        $engagement = $factory->create(ProviderEngagement::class, $org->id);
        $location = $factory->create(Location::class, $org->id);
        assert($engagement instanceof ProviderEngagement && $location instanceof Location);
        $slug = 'rls-eng-'.substr((string) Str::uuid(), 0, 8);
        DB::table('locations')->where('id', $location->id)->update(['public_listed' => true, 'public_slug' => $slug, 'city' => 'Sarajevo', 'country_code' => 'BA']);
        DB::table('provider_engagements')->where('id', $engagement->id)->update(['location_id' => $location->id, 'accepting_new_patients' => true, 'booking_enabled' => true]);
        DB::table('location_opening_hours')->insert(['organization_id' => $org->id, 'location_id' => $location->id, 'weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);

        $this->asRestricted();
        $this->getJson('/public/practices/'.$slug)->assertOk()->assertJsonPath('accepting_new_patients', true)->assertJsonCount(1, 'providers');

        $this->asRestricted();
        $this->getJson('/public/practices?city=Sarajevo&accepting_new_patients=1')->assertOk()->assertJsonFragment(['public_slug' => $slug, 'accepting_new_patients' => true]);

        $this->asRestricted();
        $showcase = app(LandingShowcase::class)->build();
        $this->assertGreaterThanOrEqual(1, $showcase['dentists']);
    }

    public function test_staff_api_works_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $org = $this->organization();
        $foreign = $this->organization();
        $user = User::create(['email' => 'rls-staff-'.Str::uuid().'@example.test', 'password_hash' => 'x', 'locale' => 'bs']);
        OrganizationMembership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'owner_admin', 'active_from' => CarbonImmutable::now()->subDay()->toDateString()]);
        $identity = PatientIdentity::create(['legal_name_enc' => EncryptedBinary::encrypt('Amina Testic')]);
        PracticeRelationship::create(['organization_id' => $org->id, 'patient_identity_id' => $identity->id, 'status' => 'active']);
        $record = OrganizationPatientRecord::create(['organization_id' => $org->id, 'patient_identity_id' => $identity->id, 'local_record_number' => 'REC-1', 'status' => 'active']);
        $token = app(PatientApiTokenService::class)->issue($user, 'Test', PatientApiTokenService::ABILITY_STAFF)->plainTextToken;

        $this->asRestricted();
        $response = $this->withToken($token)->getJson(route('staff.engagements'))->assertOk();
        $this->assertSame([$org->id], array_column((array) $response->json('data'), 'organization_id'));

        $this->asRestricted();
        $list = $this->withToken($token)->getJson(route('staff.patients.index', ['organization_id' => $org->id]))->assertOk();
        $this->assertContains($record->id, array_column((array) $list->json('data'), 'id'));

        $this->asRestricted();
        $this->withToken($token)->getJson(route('staff.patients.index', ['organization_id' => $foreign->id]))->assertNotFound();
    }

    public function test_practice_panel_access_check_works_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $org = $this->organization();
        DB::table('organizations')->where('id', $org->id)->update(['status' => 'active']);
        $user = User::create(['email' => 'rls-panel-'.Str::uuid().'@example.test', 'password_hash' => 'x', 'locale' => 'bs']);
        OrganizationMembership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'owner_admin', 'active_from' => CarbonImmutable::now()->subDay()->toDateString()]);
        $outsider = User::create(['email' => 'rls-out-'.Str::uuid().'@example.test', 'password_hash' => 'x', 'locale' => 'bs']);

        $this->asRestricted();
        $panel = Filament::getPanel('practice');
        assert($panel instanceof Panel);
        $this->assertTrue($user->canAccessPanel($panel), 'clanstvo se cita prije konteksta biznisa');
        $this->assertFalse($outsider->canAccessPanel($panel));

        // Stvaran HTTP zahtjev panela: clanstvo (ResolveTenant, prije konteksta) pa kontekst biznisa za sve ostalo.
        $this->asRestricted();
        $this->actingAs($user)->withSession(['active_organization_id' => $org->id])->get('/practice')->assertOk();

        $this->asRestricted();
        $this->actingAs($outsider)->withSession(['active_organization_id' => $org->id])->get('/practice')->assertForbidden();
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function ids(string $table, array $ids): array
    {
        $found = [];

        foreach (DB::table($table)->whereIn('id', $ids)->pluck('id') as $id) {
            if (is_string($id)) {
                $found[] = $id;
            }
        }

        return $found;
    }

    private function organization(): Organization
    {
        return Organization::create(['legal_name' => 'RLS Rem '.uniqid(), 'public_name' => 'RLS Rem', 'country_code' => 'BA']);
    }
}
