<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\AccessAuditLog;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * PX-34: TOTP kao drugi faktor osoblja (Filament AppAuthentication): QR, recovery kodovi,
 * verifikacija, audit, ogranicenje pokusaja, obaveznost za vlasnika po konfiguraciji.
 */
final class StaffTotpTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    private function provider(string $panel = 'practice'): AppAuthentication
    {
        $provider = Filament::getPanel($panel)?->getMultiFactorAuthenticationProviders()['app'] ?? null;
        $this->assertInstanceOf(AppAuthentication::class, $provider);

        return $provider;
    }

    private function staff(string $role = 'dentist'): User
    {
        $org = Organization::create(['legal_name' => 'TOTP d.o.o. '.uniqid(), 'public_name' => 'TOTP', 'country_code' => 'BA', 'status' => 'active']);
        $user = User::query()->create(['email' => 'totp-'.Str::random(6).'@example.test', 'password_hash' => Hash::make('tajna-lozinka')])->refresh();
        OrganizationMembership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => $role, 'active_from' => now()->subDay()->toDateString()]);

        return $user;
    }

    private function orgOf(User $user): string
    {
        $id = OrganizationMembership::query()->where('user_id', $user->id)->value('organization_id');

        return is_string($id) ? $id : '';
    }

    public function test_both_panels_offer_totp_with_recovery(): void
    {
        foreach (['practice', 'platform'] as $id) {
            $this->assertTrue($this->provider($id)->isRecoverable(), $id);
        }
    }

    public function test_secret_is_encrypted_and_code_is_verified(): void
    {
        $user = $this->staff();
        $provider = $this->provider();
        $secret = $provider->generateSecret();
        $this->actingAs($user, 'web');

        $this->assertStringStartsWith('data:image', $provider->generateQrCodeDataUri($secret));

        $provider->saveSecret($user, $secret);
        $user->refresh();
        $this->assertTrue($user->hasAppAuthentication());
        $this->assertNotSame($secret, DB::table('users')->where('id', $user->id)->value('app_authentication_secret'), 'Tajna se ne cuva u izvornom obliku.');

        $this->assertTrue($provider->verifyCode($provider->getCurrentCode($user), $secret));
        $this->assertFalse($provider->verifyCode('000000', $secret) && $provider->getCurrentCode($user) !== '000000');

        // Korisnik s TOTP-om ne moze zaobici drugi faktor ni kroz pacijentski/token login.
        $this->assertTrue($user->requiresLoginOtp());
    }

    public function test_recovery_codes_are_hashed_single_use_and_audited(): void
    {
        $user = $this->staff();
        $provider = $this->provider();
        $provider->saveSecret($user, $provider->generateSecret());
        $codes = $provider->generateRecoveryCodes();
        $this->assertCount(8, $codes);
        $provider->saveRecoveryCodes($user, $codes);
        $user->refresh();

        $stored = $user->getAppAuthenticationRecoveryCodes();
        $this->assertNotContains($codes[0], $stored ?? [], 'Recovery kodovi se cuvaju heshirani.');

        $this->assertTrue($provider->verifyRecoveryCode($codes[0], $user));
        $this->assertFalse($provider->verifyRecoveryCode($codes[0], $user->refresh()), 'Recovery kod je jednokratan.');
        $this->assertCount(7, $user->refresh()->getAppAuthenticationRecoveryCodes() ?? []);

        foreach (['user.totp_enabled', 'user.totp_recovery_codes_issued', 'user.totp_recovery_code_used'] as $action) {
            $this->assertTrue(AccessAuditLog::query()->where('action', $action)->where('resource_id', $user->id)->exists(), $action);
        }
    }

    public function test_disabling_totp_is_audited_and_audit_never_holds_the_secret(): void
    {
        $user = $this->staff();
        $provider = $this->provider();
        $secret = $provider->generateSecret();
        $provider->saveSecret($user, $secret);
        $provider->saveSecret($user->refresh(), null);

        $this->assertFalse($user->refresh()->hasAppAuthentication());
        $logs = AccessAuditLog::query()->where('resource_id', $user->id)->whereIn('action', ['user.totp_enabled', 'user.totp_disabled'])->get();
        $this->assertCount(2, $logs);
        $this->assertStringNotContainsString($secret, json_encode($logs->toArray(), JSON_THROW_ON_ERROR));
    }

    public function test_challenge_is_throttled_after_five_failed_attempts(): void
    {
        $user = $this->staff();
        $challenge = MultiFactorChallenge::make();

        for ($i = 0; $i < $challenge->getMaxRateLimiterAttempts(); $i++) {
            $challenge->hitRateLimiter($user);
        }

        $this->assertSame(5, $challenge->getMaxRateLimiterAttempts());
        $this->assertTrue($challenge->isRateLimited($user));
    }

    public function test_owner_must_enroll_totp_when_config_requires_it(): void
    {
        config(['auth.staff_mfa_required' => false, 'auth.owner_totp_required' => true]);
        $owner = $this->staff('owner_admin');
        $dentist = $this->staff('dentist');

        $this->actingAs($owner, 'web')->withSession(['active_organization_id' => $this->orgOf($owner)])->get('/practice')->assertRedirect('/practice/profile');
        $this->actingAs($owner, 'web')->get('/practice/profile')->assertOk();

        // Ostale uloge nisu obuhvacene.
        $this->assertNotSame(url('/practice/profile'), $this->actingAs($dentist, 'web')->withSession(['active_organization_id' => $this->orgOf($dentist)])->get('/practice')->headers->get('Location'));

        // Poslije podesavanja TOTP-a vlasnik ulazi.
        $provider = $this->provider();
        $provider->saveSecret($owner, $provider->generateSecret());
        $this->assertNotSame(url('/practice/profile'), $this->actingAs($owner->refresh(), 'web')->withSession(['active_organization_id' => $this->orgOf($owner)])->get('/practice')->headers->get('Location'));

        config(['auth.owner_totp_required' => false]);
        $other = $this->staff('owner_admin');
        $this->assertNotSame(url('/practice/profile'), $this->actingAs($other, 'web')->withSession(['active_organization_id' => $this->orgOf($other)])->get('/practice')->headers->get('Location'));
    }
}
