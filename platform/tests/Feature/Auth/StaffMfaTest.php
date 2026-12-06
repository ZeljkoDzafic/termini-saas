<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Filament\Shared\Pages\Profile;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Dvostepena prijava osoblja (kod na e-mail). Filament odlucuje o obaveznosti pri registraciji
 * ruta, pa se ovdje provjerava da oba panela imaju e-mail faktor i da obaveznost prati
 * config('auth.staff_mfa_required') (produkcija: true, deploy:check), te da korisnik cuva izbor.
 */
final class StaffMfaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_both_panels_offer_email_code_and_follow_config(): void
    {
        foreach (['practice', 'platform'] as $id) {
            $panel = Filament::getPanel($id);
            $this->assertNotNull($panel);
            $this->assertArrayHasKey('email_code', $panel->getMultiFactorAuthenticationProviders(), $id);

            config(['auth.staff_mfa_required' => true]);
            $this->assertTrue($panel->isMultiFactorAuthenticationRequired(), $id);

            config(['auth.staff_mfa_required' => false]);
            $this->assertFalse($panel->isMultiFactorAuthenticationRequired(), $id);
        }
    }

    public function test_user_stores_email_second_factor(): void
    {
        $user = User::query()->create(['email' => 'mfa-'.Str::random(6).'@example.test'])->refresh();
        $this->assertFalse($user->hasEmailAuthentication());

        $user->toggleEmailAuthentication(true);
        $this->assertTrue($user->refresh()->hasEmailAuthentication());
    }

    public function test_staff_cannot_skip_second_factor_through_patient_or_token_login(): void
    {
        config(['auth.staff_mfa_required' => true]);
        $org = Organization::create(['legal_name' => 'MFA d.o.o. '.uniqid(), 'public_name' => 'MFA', 'country_code' => 'BA', 'status' => 'active']);
        $staff = User::query()->create(['email' => 'staff-'.Str::random(6).'@example.test', 'password_hash' => Hash::make('tajna-lozinka')])->refresh();
        OrganizationMembership::create(['organization_id' => $org->id, 'user_id' => $staff->id, 'role' => 'dentist', 'active_from' => now()->subDay()->toDateString()]);
        $patient = User::query()->create(['email' => 'pac-'.Str::random(6).'@example.test', 'password_hash' => Hash::make('tajna-lozinka')])->refresh();

        $this->assertTrue($staff->requiresLoginOtp());
        $this->assertFalse($patient->requiresLoginOtp());

        // Lozinka sama ne daje token ni sesiju nalogu osoblja: trazi se kod.
        $this->postJson('/patient/token', ['email' => $staff->email, 'password' => 'tajna-lozinka'])
            ->assertOk()->assertJsonPath('status', 'otp_required');
        $this->postJson('/staff/token', ['email' => $staff->email, 'password' => 'tajna-lozinka'])
            ->assertOk()->assertJsonPath('status', 'otp_required');

        // Pacijent bez clanstva i dalje dobija token odmah.
        $this->postJson('/patient/token', ['email' => $patient->email, 'password' => 'tajna-lozinka'])
            ->assertOk()->assertJsonPath('status', 'authenticated');

        config(['auth.staff_mfa_required' => false]);
        $this->assertFalse($staff->requiresLoginOtp());
    }

    public function test_mfa_can_be_turned_off_or_forced_per_user(): void
    {
        config(['auth.staff_mfa_required' => true]);
        $org = Organization::create(['legal_name' => 'MFA po korisniku '.uniqid(), 'public_name' => 'MFA', 'country_code' => 'BA', 'status' => 'active']);
        $demo = User::query()->create(['email' => 'demo-'.Str::random(6).'@example.test', 'password_hash' => Hash::make('tajna-lozinka')])->refresh();
        OrganizationMembership::create(['organization_id' => $org->id, 'user_id' => $demo->id, 'role' => 'owner_admin', 'active_from' => now()->subDay()->toDateString()]);
        $patient = User::query()->create(['email' => 'pac-'.Str::random(6).'@example.test', 'password_hash' => Hash::make('tajna-lozinka')])->refresh();
        $demo->toggleEmailAuthentication(true);

        $this->assertSame(User::MFA_DEFAULT, $demo->mfaMode());
        $this->assertTrue($demo->requiresLoginOtp());

        // Iskljuceno: ni globalno pravilo ni ranije ukljucen e-mail kod ne traze kod.
        $demo->setMfaMode(User::MFA_OFF);
        $demo->refresh();
        $this->assertSame(User::MFA_OFF, $demo->mfaMode());
        $this->assertFalse($demo->requiresLoginOtp());
        $this->assertFalse($demo->hasEmailAuthentication());
        $this->postJson('/staff/token', ['email' => $demo->email, 'password' => 'tajna-lozinka'])
            ->assertOk()->assertJsonPath('status', 'authenticated');

        $this->actingAs($demo, 'web');
        foreach (['practice', 'platform'] as $id) {
            $panel = Filament::getPanel($id);
            $this->assertNotNull($panel);
            $this->assertFalse($panel->isMultiFactorAuthenticationRequired(), $id);
        }

        // Uvijek: kod se trazi i kad je globalno pravilo iskljuceno, i za nalog bez clanstva.
        config(['auth.staff_mfa_required' => false]);
        $patient->setMfaMode(User::MFA_ALWAYS);
        $this->assertTrue($patient->refresh()->requiresLoginOtp());

        // Nazad na globalno pravilo.
        $demo->setMfaMode(User::MFA_DEFAULT);
        config(['auth.staff_mfa_required' => true]);
        $this->assertTrue($demo->refresh()->requiresLoginOtp());
        $this->assertTrue($demo->hasEmailAuthentication());
    }

    public function test_users_mfa_command_sets_mode(): void
    {
        $user = User::query()->create(['email' => 'cmd-'.Str::random(6).'@example.test'])->refresh();

        $this->artisanCommand('users:mfa', ['email' => $user->email, 'mode' => 'off'])->assertSuccessful();
        $this->assertTrue($user->refresh()->mfa_exempt);

        $this->artisanCommand('users:mfa', ['email' => $user->email, 'mode' => 'nesto'])->assertFailed();
        $this->artisanCommand('users:mfa', ['email' => 'nema@example.test', 'mode' => 'off'])->assertFailed();
    }

    public function test_user_manages_own_second_factor_on_profile_in_both_panels(): void
    {
        config(['auth.staff_mfa_required' => false]);
        $admin = User::query()->create(['email' => 'prof-'.Str::random(6).'@example.test', 'is_platform_admin' => true])->refresh();

        foreach (['platform' => '/platform/profile', 'practice' => '/practice/profile'] as $panel => $url) {
            Filament::setCurrentPanel(Filament::getPanel($panel));
            $this->actingAs($admin, 'web');
            Livewire::test(Profile::class)->assertOk()->assertSee(__('filament-panels::auth/pages/edit-profile.multi_factor_authentication.label'));
        }

        Filament::setCurrentPanel(Filament::getPanel('platform'));
        $this->actingAs($admin, 'web')->get('/platform/profile')->assertOk();
    }
}
