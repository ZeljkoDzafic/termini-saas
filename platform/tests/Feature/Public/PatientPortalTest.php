<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Livewire\Patient\PatientPortal;
use App\Models\ConsentGrant;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pacijentski portal (App\Livewire\Patient\*). Do sada je postojao samo JSON endpoint bez ijedne
 * stranice, pa se pacijent faktički nije mogao prijaviti ni vidjeti svoje podatke.
 *
 * Najvažnije što se ovdje dokazuje je GRANICA: portal čita `withoutTenantScope()` (pacijent je
 * globalni identitet koji se liječi u više ordinacija), pa jedina odbrana je da se identitet
 * izvodi ISKLJUČIVO iz prijavljenog korisnika. Test dokazuje da pacijent A ne vidi ništa od
 * pacijenta B i da ne može opozvati tuđu saglasnost pogađanjem UUID-a.
 */
final class PatientPortalTest extends TestCase
{
    use DatabaseTransactions;

    public function test_portal_requires_authentication(): void
    {
        $this->get(route('patient.portal'))->assertRedirect();
    }

    public function test_login_page_is_reachable_anonymously_and_offers_emergency_without_signing_in(): void
    {
        $response = $this->get(route('patient.login-page'));

        $response->assertOk();
        $response->assertSee(__('ui.portal_login_title'));
        // Ustav §1 / pravilo 8: hitni kontakt dostupan i sa ekrana za prijavu.
        $response->assertSee(route('public.emergency'), false);
    }

    public function test_patient_sees_own_consents_but_never_another_patients(): void
    {
        [$mine, $myUser] = $this->makePatientWithUser();
        [$other] = $this->makePatientWithUser();

        $recipient = $this->makeOrganization('Prima ordinacija');

        $myGrant = $this->makeConsent($mine, $recipient);
        $foreignGrant = $this->makeConsent($other, $recipient);

        $this->actingAs($myUser);

        // `Livewire::test()` i `call()` su po stubu `mixed`, pa se lanac razdvaja i tip suzava
        // jednom — inace PHPStan prijavljuje poziv nad mixed na svakoj asertaciji.
        /** @var Testable $component */
        $component = Livewire::test(PatientPortal::class);
        $component->call('setTab', 'consents');

        // Pozivi se NE ulancavaju: Livewire stub tipizira i `assertSee()` kao mixed, pa svaki
        // sljedeci clan lanca PHPStan vidi kao poziv nad mixed.
        $component->assertSee('Prima ordinacija');
        // Kartica saglasnosti prikazuje kategorije (prevedene gdje postoji prevod), ne svrhu.
        $component->assertSee($myGrant->scopes[0]);
        $component->assertDontSee($foreignGrant->id);
    }

    public function test_patient_cannot_revoke_another_patients_consent_by_guessing_its_id(): void
    {
        [, $myUser] = $this->makePatientWithUser();
        [$other] = $this->makePatientWithUser();

        $foreignGrant = $this->makeConsent($other, $this->makeOrganization('Tuđa ordinacija'));

        $this->actingAs($myUser);

        Livewire::test(PatientPortal::class)
            ->call('revokeConsent', $foreignGrant->id)
            ->assertSet('notice', __('ui.portal_consent_not_found'));

        $this->assertNull(
            ConsentGrant::query()->whereKey($foreignGrant->id)->sole()->revoked_at,
            'Tuđa saglasnost NE SMIJE biti opozvana — Livewire prima ID sa klijenta.',
        );
    }

    public function test_patient_can_revoke_own_consent(): void
    {
        [$mine, $myUser] = $this->makePatientWithUser();
        $grant = $this->makeConsent($mine, $this->makeOrganization('Moja ordinacija'));

        $this->actingAs($myUser);

        Livewire::test(PatientPortal::class)
            ->call('revokeConsent', $grant->id)
            ->assertSet('notice', __('ui.portal_consent_revoked'));

        $this->assertNotNull(ConsentGrant::query()->whereKey($grant->id)->sole()->revoked_at);
    }

    public function test_staff_account_without_patient_record_sees_nothing_instead_of_guessing(): void
    {
        $staff = User::create([
            'email' => 'osoblje-'.Str::random(8).'@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
        ]);

        $this->actingAs($staff);

        /** @var Testable $component */
        $component = Livewire::test(PatientPortal::class);
        $component->assertSet('tab', 'appointments');
        $component->assertSee(__('ui.portal_no_patient_record'));
    }

    /**
     * @return array{0: PatientIdentity, 1: User}
     */
    private function makePatientWithUser(): array
    {
        $user = User::create([
            'email' => 'pacijent-'.Str::random(8).'@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
        ]);

        $patient = PatientIdentity::create(['user_id' => $user->id]);

        return [$patient, $user];
    }

    private function makeOrganization(string $publicName): Organization
    {
        return Organization::create([
            'legal_name' => $publicName.' d.o.o. '.Str::random(6),
            'public_name' => $publicName,
            'country_code' => 'BA',
        ]);
    }

    private function makeConsent(PatientIdentity $patient, Organization $recipient): ConsentGrant
    {
        return ConsentGrant::create([
            'patient_identity_id' => $patient->id,
            'recipient_organization_id' => $recipient->id,
            'source_organization_ids' => [],
            'scopes' => ['clinical_summary'],
            'purpose' => 'treatment',
            'status' => 'active',
            'valid_from' => now()->subDay(),
            'notice_version' => 'v1',
        ]);
    }
}
