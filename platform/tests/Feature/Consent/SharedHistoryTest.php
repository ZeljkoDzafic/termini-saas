<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Domain\Consent\ConsentGrantService;
use App\Domain\Consent\SharedHistoryReader;
use App\Livewire\Patient\PatientPortal;
use App\Models\ConsentGrant;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\User;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pacijent dijeli istoriju sa novom ordinacijom (consent_grant), a ordinacija je cita
 * (SharedHistoryReader): samo uz aktivan grant, samo izabrane kategorije, sa auditom.
 */
final class SharedHistoryTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantContext::class)->forget();
    }

    public function test_recipient_reads_only_granted_scopes_from_source_and_access_is_audited(): void
    {
        [$source, $recipient, $patient, $dentist] = $this->scenario();

        $grant = app(ConsentGrantService::class)->grant($patient, $recipient->id, [], ['allergies'], 'treatment', 'v1');

        $sources = app(SharedHistoryReader::class)->read($dentist, $recipient, $patient);

        $this->assertCount(1, $sources);
        $this->assertSame('Izvorna Ordinacija', $sources[0]['organization']);
        $this->assertSame(['allergies'], $sources[0]['scopes']);
        $this->assertSame('Penicilin', $sources[0]['allergies'][0]['text']);
        $this->assertTrue($sources[0]['allergies'][0]['critical']);
        // Lijek postoji u izvoru, ali kategorija nije podijeljena.
        $this->assertSame([], $sources[0]['medications']);

        $this->assertDatabaseHas('access_audit_logs', [
            'action' => 'consent.shared_read',
            'consent_grant_id' => $grant->id,
            'patient_identity_id' => $patient->id,
            'acting_organization_id' => $recipient->id,
        ]);
    }

    public function test_no_grant_revoked_grant_or_foreign_staff_sees_nothing(): void
    {
        [$source, $recipient, $patient, $dentist] = $this->scenario();
        $reader = app(SharedHistoryReader::class);

        $this->assertSame([], $reader->read($dentist, $recipient, $patient));
        $this->assertFalse($reader->hasActiveGrant($recipient->id, $patient->id));

        $grant = app(ConsentGrantService::class)->grant($patient, $recipient->id, [], ['allergies', 'medications'], 'treatment', 'v1');
        $this->assertTrue($reader->hasActiveGrant($recipient->id, $patient->id));

        // Osoblje TRECE ordinacije (bez granta) ne cita nista ni kad pita za "svoju" ordinaciju.
        $other = $this->organization('Treca Ordinacija');
        $outsider = $this->staff($other, 'dentist');
        $this->assertSame([], $reader->read($outsider, $other, $patient));

        // Recepcija primaoca nema ClinicalRead.
        $reception = $this->staff($recipient, 'reception');
        $this->assertSame([], $reader->read($reception, $recipient, $patient));

        app(ConsentGrantService::class)->revoke($grant);
        $this->assertSame([], $reader->read($dentist, $recipient, $patient));
    }

    public function test_expired_grant_gives_no_access(): void
    {
        [$source, $recipient, $patient, $dentist] = $this->scenario();
        $grant = app(ConsentGrantService::class)->grant($patient, $recipient->id, [], ['allergies'], 'treatment', 'v1', CarbonImmutable::now()->addDay());
        ConsentGrant::query()->whereKey($grant->id)->update(['valid_until' => CarbonImmutable::now()->subMinute()]);

        $this->assertSame([], app(SharedHistoryReader::class)->read($dentist, $recipient, $patient));
    }

    public function test_grant_for_other_purpose_does_not_open_clinical_history(): void
    {
        [$source, $recipient, $patient, $dentist] = $this->scenario();
        $reader = app(SharedHistoryReader::class);

        app(ConsentGrantService::class)->grant($patient, $recipient->id, [], ['allergies', 'medications'], 'billing', 'v1');

        $this->assertSame([], $reader->read($dentist, $recipient, $patient));
        $this->assertFalse($reader->hasActiveGrant($recipient->id, $patient->id));
    }

    public function test_only_current_signed_medications_are_shared(): void
    {
        [$source, $recipient, $patient, $dentist] = $this->scenario();

        DB::transaction(function () use ($source, $patient): void {
            app(SetsPostgresTenantVariable::class)->set($source->id);
            $old = (string) Str::uuid();
            DB::table('medications')->insert(['id' => $old, 'organization_id' => $source->id, 'patient_identity_id' => $patient->id, 'medication_text' => 'Amoksicilin', 'dosage_text' => '250 mg', 'record_status' => 'corrected']);
            DB::table('medications')->insert(['id' => (string) Str::uuid(), 'organization_id' => $source->id, 'patient_identity_id' => $patient->id, 'medication_text' => 'Amoksicilin', 'dosage_text' => '500 mg', 'record_status' => 'signed', 'supersedes_id' => $old]);
            DB::table('medications')->insert(['id' => (string) Str::uuid(), 'organization_id' => $source->id, 'patient_identity_id' => $patient->id, 'medication_text' => 'Pogresan unos', 'record_status' => 'entered_in_error']);
            DB::table('medications')->insert(['id' => (string) Str::uuid(), 'organization_id' => $source->id, 'patient_identity_id' => $patient->id, 'medication_text' => 'Nepotpisan', 'record_status' => 'draft']);
        });

        app(ConsentGrantService::class)->grant($patient, $recipient->id, [], ['medications'], 'treatment', 'v1');
        $sources = app(SharedHistoryReader::class)->read($dentist, $recipient, $patient);

        $shared = array_map(fn (array $m): string => $m['text'].' '.($m['dosage'] ?? ''), $sources[0]['medications']);
        sort($shared);
        $this->assertSame(['Amoksicilin 500 mg', 'Aspirin '], $shared);
    }

    public function test_erroneous_corrected_and_draft_tooth_events_are_not_shared(): void
    {
        [$source, $recipient, $patient, $dentist] = $this->scenario();

        DB::transaction(function () use ($source, $patient): void {
            app(SetsPostgresTenantVariable::class)->set($source->id);
            foreach (['signed' => 'K02.1', 'entered_in_error' => 'K04.0', 'corrected' => 'K02.0', 'draft' => 'K03.0'] as $status => $code) {
                DB::table('tooth_events')->insert(['id' => (string) Str::uuid(), 'organization_id' => $source->id, 'patient_identity_id' => $patient->id, 'dentition' => 'permanent', 'tooth_code' => '16', 'event_type' => 'finding', 'clinical_code' => $code, 'record_status' => $status]);
            }
        });

        app(ConsentGrantService::class)->grant($patient, $recipient->id, [], ['dental_history'], 'treatment', 'v1');
        $sources = app(SharedHistoryReader::class)->read($dentist, $recipient, $patient);

        $this->assertSame(['K02.1'], array_column($sources[0]['dental_history'], 'code'));
    }

    public function test_tenant_variable_is_restored_to_recipient_after_reading_inside_outer_transaction(): void
    {
        [$source, $recipient, $patient, $dentist] = $this->scenario();
        app(ConsentGrantService::class)->grant($patient, $recipient->id, [], ['allergies'], 'treatment', 'v1');

        DB::transaction(function () use ($recipient, $patient, $dentist): void {
            app(SetsPostgresTenantVariable::class)->set($recipient->id);
            app(SharedHistoryReader::class)->read($dentist, $recipient, $patient);

            $current = (array) DB::selectOne("select current_setting('dentalhub.organization_id', true) as v");
            $this->assertSame($recipient->id, $current['v'] ?? null);
        });
    }

    public function test_patient_shares_chart_from_portal_and_cannot_target_unlisted_practice(): void
    {
        [$source, $recipient, $patient] = $this->scenario();
        $user = User::query()->create(['email' => 'share-'.Str::random(6).'@example.test']);
        $patient->forceFill(['user_id' => $user->id])->save();
        DB::table('locations')->insert(['id' => (string) Str::uuid(), 'organization_id' => $recipient->id, 'name' => 'Primalac', 'timezone' => 'Europe/Sarajevo', 'public_listed' => true]);
        $hidden = $this->organization('Skrivena Ordinacija');

        $this->actingAs($user, 'web');

        $portal = Livewire::test(PatientPortal::class);
        $portal->call('setTab', 'consents');
        $portal->assertSee('Primalac Ordinacija');
        $portal->assertDontSee('Skrivena Ordinacija');

        $portal->set('shareOrganizationId', $hidden->id)->call('shareChart');
        $this->assertSame(0, ConsentGrant::query()->where('recipient_organization_id', $hidden->id)->count());

        $portal->set('shareOrganizationId', $recipient->id)->set('shareScopes', ['allergies', 'dental_history'])->set('shareDuration', '30')->call('shareChart');
        $grant = ConsentGrant::query()->where('recipient_organization_id', $recipient->id)->where('patient_identity_id', $patient->id)->first();
        $this->assertNotNull($grant);
        $this->assertSame(['allergies', 'dental_history'], $grant->scopes);
        $this->assertNotNull($grant->valid_until);
    }

    public function test_api_me_lists_consents_and_share_options_and_store_rejects_unlisted_practice(): void
    {
        [$source, $recipient, $patient] = $this->scenario();
        $user = User::query()->create(['email' => 'api-share-'.Str::random(6).'@example.test']);
        $patient->forceFill(['user_id' => $user->id])->save();
        $hidden = $this->organization('Skrivena API');

        $this->actingAs($user, 'web');

        // Izvor (odnos postoji) je ponudjen, skrivena ordinacija nije.
        /** @var array{patient_identity_id: string, share_options: list<array{id: string}>, consents: list<array{scopes: list<string>}>} $me */
        $me = $this->getJson('/patient/me')->assertOk()->json();
        $this->assertSame($patient->id, $me['patient_identity_id']);
        $this->assertContains($source->id, array_column($me['share_options'], 'id'));
        $this->assertNotContains($hidden->id, array_column($me['share_options'], 'id'));

        $payload = ['scopes' => ['allergies'], 'purpose' => 'treatment', 'notice_version' => 'app-v1'];
        $this->postJson("/patients/{$patient->id}/consents", ['recipient_organization_id' => $hidden->id] + $payload)->assertStatus(422);
        $this->postJson("/patients/{$patient->id}/consents", ['recipient_organization_id' => $source->id, 'purpose' => 'marketing'] + $payload)->assertStatus(422);
        $this->postJson("/patients/{$patient->id}/consents", ['recipient_organization_id' => $source->id] + $payload)->assertCreated();

        /** @var array{consents: list<array{scopes: list<string>}>} $me */
        $me = $this->getJson('/patient/me')->assertOk()->json();
        $this->assertSame(['allergies'], $me['consents'][0]['scopes']);
    }

    public function test_api_me_for_account_without_patient_identity_is_empty(): void
    {
        $user = User::query()->create(['email' => 'no-patient-'.Str::random(6).'@example.test']);
        $this->actingAs($user, 'web');

        $this->getJson('/patient/me')->assertOk()->assertExactJson(['patient_identity_id' => null, 'consents' => [], 'share_options' => []]);
    }

    /**
     * @return array{Organization, Organization, PatientIdentity, User}
     */
    private function scenario(): array
    {
        $source = $this->organization('Izvorna Ordinacija');
        $recipient = $this->organization('Primalac Ordinacija');
        $patient = PatientIdentity::create([]);
        PracticeRelationship::create(['organization_id' => $source->id, 'patient_identity_id' => $patient->id, 'status' => 'active']);

        DB::transaction(function () use ($source, $patient): void {
            app(SetsPostgresTenantVariable::class)->set($source->id);
            DB::table('allergies')->insert(['id' => (string) Str::uuid(), 'organization_id' => $source->id, 'patient_identity_id' => $patient->id, 'substance_text' => 'Penicilin', 'criticality' => 'high']);
            DB::table('medications')->insert(['id' => (string) Str::uuid(), 'organization_id' => $source->id, 'patient_identity_id' => $patient->id, 'medication_text' => 'Aspirin', 'record_status' => 'signed']);
        });

        return [$source, $recipient, $patient, $this->staff($recipient, 'dentist')];
    }

    private function organization(string $name): Organization
    {
        return Organization::create(['legal_name' => $name.' d.o.o. '.uniqid(), 'public_name' => $name, 'country_code' => 'BA', 'status' => 'active']);
    }

    private function staff(Organization $organization, string $role): User
    {
        $user = User::query()->create(['email' => $role.'-'.Str::random(8).'@example.test']);
        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => $role,
            'active_from' => CarbonImmutable::now()->subDay()->toDateString(),
        ]);

        return $user;
    }
}
