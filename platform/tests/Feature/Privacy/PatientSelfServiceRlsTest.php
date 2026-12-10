<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Domain\Billing\PatientFinanceReader;
use App\Domain\Notifications\Marketing\PatientMarketingConsentService;
use App\Enums\AppointmentStatus;
use App\Livewire\Patient\PatientPortal;
use App\Models\Appointment;
use App\Models\AppointmentDeposit;
use App\Models\ClientPackage;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\MarketingConsent;
use App\Models\Organization;
use App\Models\PackageRedemption;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\ServicePackage;
use App\Models\User;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\CrossTenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Klijentski portal pod PRODUKCIJSKOM DB ulogom (migracija 000090): termini, paketi, avansi i marketinski pristanak
 * se vide i mijenjaju samo za vlastiti identitet, kod svih biznisa; tuđi redovi i upis finansijskih podataka ne.
 */
final class PatientSelfServiceRlsTest extends TestCase
{
    use DatabaseTransactions;
    use RestrictedDatabaseRole;

    private Organization $orgA;

    private Organization $orgB;

    private PatientIdentity $me;

    private PatientIdentity $other;

    private User $user;

    /** @var array<string, string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRestrictedRole();

        $factory = new TenantOwnedRowFactory;
        $this->orgA = Organization::create(['legal_name' => 'SS-A '.uniqid(), 'public_name' => 'Biznis A', 'country_code' => 'BA']);
        $this->orgB = Organization::create(['legal_name' => 'SS-B '.uniqid(), 'public_name' => 'Biznis B', 'country_code' => 'BA']);
        $this->user = User::create(['email' => 'ss-'.uniqid().'@example.test', 'password_hash' => bcrypt('x')]);
        $this->me = PatientIdentity::create(['user_id' => $this->user->id]);
        $this->other = PatientIdentity::create([]);

        foreach ([['a', $this->orgA], ['b', $this->orgB]] as [$key, $org]) {
            $locationId = $factory->create(Location::class, $org->id)->getKey();
            $this->assertIsString($locationId);
            PracticeRelationship::create(['organization_id' => $org->id, 'patient_identity_id' => $this->me->id, 'status' => 'active']);
            $servicePackage = ServicePackage::create(['organization_id' => $org->id, 'name' => 'Paket '.$key, 'sessions' => 5, 'price' => '100.00']);

            foreach ([['me', $this->me], ['other', $this->other]] as [$who, $patient]) {
                $appointment = Appointment::create([
                    'organization_id' => $org->id,
                    'location_id' => $locationId,
                    'patient_identity_id' => $patient->id,
                    'slot' => new TimeRange(CarbonImmutable::now()->addDays(3), CarbonImmutable::now()->addDays(3)->addMinutes(30)),
                    'status' => AppointmentStatus::Confirmed,
                ]);
                $package = ClientPackage::create([
                    'organization_id' => $org->id,
                    'service_package_id' => $servicePackage->id,
                    'patient_identity_id' => $patient->id,
                    'name' => 'Paket '.$key.' '.$who,
                    'sessions_total' => 5,
                    'sessions_remaining' => 4,
                    'session_value' => '20.00',
                ]);
                $redemption = PackageRedemption::create(['organization_id' => $org->id, 'client_package_id' => $package->id, 'type' => 'sale', 'sessions' => 5, 'balance_after' => 5]);
                $invoice = Invoice::create(['organization_id' => $org->id, 'patient_identity_id' => $patient->id]);
                $deposit = AppointmentDeposit::create([
                    'organization_id' => $org->id,
                    'appointment_id' => $appointment->id,
                    'invoice_id' => $invoice->id,
                    'amount' => '15.00',
                    'expires_at' => CarbonImmutable::now()->addDay(),
                ]);

                $this->ids["appointment_{$key}_{$who}"] = $appointment->id;
                $this->ids["package_{$key}_{$who}"] = $package->id;
                $this->ids["redemption_{$key}_{$who}"] = $redemption->id;
                $this->ids["deposit_{$key}_{$who}"] = $deposit->id;
            }
        }
    }

    public function test_without_patient_context_the_restricted_role_sees_nothing(): void
    {
        $this->asRestricted();

        foreach (['appointments', 'client_packages', 'package_redemptions', 'appointment_deposits', 'marketing_consents'] as $table) {
            $this->assertSame(0, $this->rowCount($table), "{$table} mora biti prazan bez konteksta (fail-closed).");
        }
    }

    public function test_patient_reads_only_own_rows_across_all_businesses_and_cannot_write_finance(): void
    {
        $this->asRestricted();

        CrossTenantAccess::forPatient($this->me->id, function (): void {
            $this->assertEqualsCanonicalizing([$this->ids['appointment_a_me'], $this->ids['appointment_b_me']], $this->idsOf('appointments'));
            $this->assertEqualsCanonicalizing([$this->ids['package_a_me'], $this->ids['package_b_me']], $this->idsOf('client_packages'));
            $this->assertEqualsCanonicalizing([$this->ids['redemption_a_me'], $this->ids['redemption_b_me']], $this->idsOf('package_redemptions'));
            $this->assertEqualsCanonicalizing([$this->ids['deposit_a_me'], $this->ids['deposit_b_me']], $this->idsOf('appointment_deposits'));

            // Read-only: nijedna izmjena finansijskih podataka ni termina kroz klijentsku politiku.
            $this->assertSame(0, DB::update('UPDATE client_packages SET sessions_remaining = 5 WHERE id = ?', [$this->ids['package_a_me']]));
            $this->assertSame(0, DB::update("UPDATE appointments SET status = 'cancelled' WHERE id = ?", [$this->ids['appointment_a_me']]));
            $this->assertSame(0, DB::update("UPDATE appointment_deposits SET status = 'refunded' WHERE id = ?", [$this->ids['deposit_a_me']]));
            $this->assertSame(0, DB::delete('DELETE FROM package_redemptions WHERE id = ?', [$this->ids['redemption_a_me']]));
        });
    }

    public function test_patient_cannot_insert_finance_rows(): void
    {
        $packageId = DB::table('service_packages')->where('organization_id', $this->orgA->id)->value('id');
        $this->asRestricted();

        $this->assertRlsViolation(fn () => CrossTenantAccess::forPatient($this->me->id, fn () => DB::insert(
            'INSERT INTO client_packages (organization_id, service_package_id, patient_identity_id, name, sessions_total, sessions_remaining, session_value) VALUES (?, ?, ?, ?, 5, 5, 20)',
            [$this->orgA->id, $packageId, $this->me->id, 'Falsifikat'],
        )));
    }

    public function test_marketing_consent_policies_are_scoped_to_own_identity_and_relationship(): void
    {
        $this->asOwner();
        $theirs = MarketingConsent::create([
            'organization_id' => $this->orgA->id, 'patient_identity_id' => $this->other->id, 'purpose' => 'recall',
            'source' => 'in_practice', 'notice_version' => 'recall-v1', 'granted_at' => now(),
        ]);
        $this->asRestricted();

        CrossTenantAccess::forPatient($this->me->id, function () use ($theirs): void {
            $this->assertNotContains($theirs->id, $this->idsOf('marketing_consents'), 'tuđi pristanak se ne vidi');
            $this->assertSame(0, DB::update('UPDATE marketing_consents SET revoked_at = now() WHERE id = ?', [$theirs->id]), 'tuđi pristanak se ne mijenja');
            $this->assertSame(0, DB::delete('DELETE FROM marketing_consents WHERE id = ?', [$theirs->id]), 'nema DELETE');
        });

        // INSERT: tuđi identitet, tuđ izvor i već opozvan red su odbijeni.
        foreach ([
            [$this->orgA->id, $this->other->id, 'patient_portal', null],
            [$this->orgA->id, $this->me->id, 'in_practice', null],
            [$this->orgA->id, $this->me->id, 'patient_portal', '2026-01-01'],
        ] as [$org, $identity, $source, $revokedAt]) {
            $this->assertRlsViolation(fn () => CrossTenantAccess::forPatient($this->me->id, fn () => DB::insert(
                'INSERT INTO marketing_consents (organization_id, patient_identity_id, purpose, source, notice_version, revoked_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$org, $identity, 'recall', $source, 'recall-v1', $revokedAt],
            )));
        }

        // Biznis bez aktivnog odnosa sa klijentom.
        $stranger = Organization::create(['legal_name' => 'SS-C '.uniqid(), 'public_name' => 'Biznis C', 'country_code' => 'BA']);
        $this->assertRlsViolation(fn () => CrossTenantAccess::forPatient($this->me->id, fn () => DB::insert(
            'INSERT INTO marketing_consents (organization_id, patient_identity_id, purpose, source, notice_version) VALUES (?, ?, ?, ?, ?)',
            [$stranger->id, $this->me->id, 'recall', 'patient_portal', 'recall-v1'],
        )));
    }

    public function test_portal_lists_cancels_and_gives_or_revokes_marketing_consent_under_restricted_role(): void
    {
        $this->asRestricted();
        $this->actingAs($this->user);

        /** @var Testable $component */
        $component = Livewire::test(PatientPortal::class);
        $this->assertStringContainsString('Biznis A', $component->html());
        $this->assertStringContainsString('Biznis B', $component->html());

        // Marketing: uključi, provjeri, povuci.
        $this->asRestricted();
        $component->set('tab', 'messages')->call('grantMarketing', $this->orgA->id, 'recall')
            ->assertSet('notice', __('portal_self.marketing_granted'));
        $this->asOwner();
        $this->assertSame(1, MarketingConsent::withoutTenantScope()->where('organization_id', $this->orgA->id)->where('patient_identity_id', $this->me->id)->whereNull('revoked_at')->count());
        $this->assertSame('patient_portal', MarketingConsent::withoutTenantScope()->where('patient_identity_id', $this->me->id)->value('source'));
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'marketing_consent.grant')->where('patient_identity_id', $this->me->id)->exists());

        // Isti zahtjev ponovo: bez promjene (idempotentno).
        $this->asRestricted();
        $component->call('grantMarketing', $this->orgA->id, 'recall')->assertSet('notice', __('portal_self.marketing_unchanged'));

        // Tuđ biznis (bez odnosa) ne prima pristanak.
        $stranger = Organization::create(['legal_name' => 'SS-D '.uniqid(), 'public_name' => 'Biznis D', 'country_code' => 'BA']);
        $this->asRestricted();
        $component->call('grantMarketing', $stranger->id, 'recall')->assertSet('notice', __('portal_self.marketing_unchanged'));

        $this->asRestricted();
        $component->call('revokeMarketing', $this->orgA->id, 'recall')->assertSet('notice', __('portal_self.marketing_revoked'));
        $this->asOwner();
        $this->assertNotNull(MarketingConsent::withoutTenantScope()->where('patient_identity_id', $this->me->id)->value('revoked_at'), 'red se ne briše');
        $this->assertSame(0, MarketingConsent::withoutTenantScope()->where('organization_id', $stranger->id)->count());
    }

    public function test_portal_shows_own_packages_and_deposits_only(): void
    {
        $this->asRestricted();
        $this->actingAs($this->user);

        /** @var Testable $portal */
        $portal = Livewire::test(PatientPortal::class);
        $portal->call('setTab', 'packages');
        $html = $portal->html();
        $this->assertStringContainsString('Paket a me', $html);
        $this->assertStringContainsString('Paket b me', $html);
        $this->assertStringNotContainsString('Paket a other', $html);
        $this->assertStringNotContainsString('Paket b other', $html);
        $this->assertStringContainsString(__('portal_self.deposit_status_pending'), $html);

        $this->asRestricted();
        $reader = app(PatientFinanceReader::class);
        $this->assertCount(2, $reader->packages($this->me));
        $this->assertCount(2, $reader->deposits($this->me));
        $this->assertCount(2, $reader->packages($this->other), 'drugi klijent vidi samo svoja dva');
    }

    public function test_portal_marketing_service_overview_requires_relationship(): void
    {
        $this->asRestricted();
        $overview = app(PatientMarketingConsentService::class)->overview($this->me);

        $this->assertEqualsCanonicalizing(['Biznis A', 'Biznis B'], array_map(static fn (array $row): string => $row['organization']->public_name, $overview));
        $this->assertSame([], app(PatientMarketingConsentService::class)->overview($this->other), 'bez odnosa nema biznisa');
    }

    private function rowCount(string $table): int
    {
        return count(DB::select("SELECT id FROM {$table}"));
    }

    /**
     * @return list<string>
     */
    private function idsOf(string $table): array
    {
        /** @var list<object{id: string}> $rows */
        $rows = DB::select("SELECT id FROM {$table}");

        return array_map(static fn (object $r): string => $r->id, $rows);
    }

    private function assertRlsViolation(\Closure $callback): void
    {
        try {
            DB::transaction(static fn (): mixed => $callback());
            $this->fail('Očekivano odbijanje RLS politike.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('row-level security', $e->getMessage());
        }
    }
}
