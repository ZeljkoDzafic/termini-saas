<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Mail\PatientOtpCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * T401 — pacijentski login preko `users` naloga sa opcionim OTP korakom (App\Domain\Identity\PatientOtpService,
 * App\Http\Controllers\PatientAuthController). OTP okidac je `users.mfa_required`: acceptance
 * kriterij "MFA je dostupno opciono za pacijenta" znaci da vecina pacijenata (default false)
 * preskace drugi korak, dok eksplicitno true (isti flag kao za osoblje) uvijek trazi kod.
 */
final class PatientAuthTest extends TestCase
{
    use DatabaseTransactions;

    public function test_correct_password_without_mfa_logs_in_immediately(): void
    {
        User::create([
            'email' => 'pacijent-bez-mfa@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => false,
        ]);

        $response = $this->postJson('/patient/login', [
            'email' => 'pacijent-bez-mfa@test.test',
            'password' => 'lozinka123',
        ]);

        $response->assertOk()->assertJson(['status' => 'authenticated']);
        $this->assertTrue(Auth::guard('web')->check());
    }

    public function test_correct_password_and_correct_otp_logs_in(): void
    {
        Mail::fake();

        $user = User::create([
            'email' => 'pacijent-mfa@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => true,
        ]);

        $loginResponse = $this->postJson('/patient/login', [
            'email' => 'pacijent-mfa@test.test',
            'password' => 'lozinka123',
        ]);

        $loginResponse->assertOk()->assertJson(['status' => 'otp_required']);
        $loginToken = $loginResponse->json('login_token');
        $this->assertSame($user->id, $loginToken);

        $code = $this->capturedOtpCode($user);

        $verifyResponse = $this->postJson('/patient/login/verify-otp', [
            'login_token' => $loginToken,
            'code' => $code,
        ]);

        $verifyResponse->assertOk()->assertJson(['status' => 'authenticated']);
        $this->assertTrue(Auth::guard('web')->check());
        $this->assertSame($user->id, Auth::guard('web')->id());
    }

    public function test_correct_password_and_wrong_otp_fails(): void
    {
        Mail::fake();

        $user = User::create([
            'email' => 'pacijent-pogresan-otp@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => true,
        ]);

        $loginResponse = $this->postJson('/patient/login', [
            'email' => 'pacijent-pogresan-otp@test.test',
            'password' => 'lozinka123',
        ]);
        $loginResponse->assertOk();

        $verifyResponse = $this->postJson('/patient/login/verify-otp', [
            'login_token' => $user->id,
            'code' => '000000',
        ]);

        $verifyResponse->assertStatus(401);
        $this->assertFalse(Auth::guard('web')->check());
    }

    public function test_reused_otp_code_fails_on_second_attempt(): void
    {
        Mail::fake();

        $user = User::create([
            'email' => 'pacijent-jednokratno@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => true,
        ]);

        $this->postJson('/patient/login', [
            'email' => 'pacijent-jednokratno@test.test',
            'password' => 'lozinka123',
        ])->assertOk();

        $code = $this->capturedOtpCode($user);

        $this->postJson('/patient/login/verify-otp', [
            'login_token' => $user->id,
            'code' => $code,
        ])->assertOk()->assertJson(['status' => 'authenticated']);

        Auth::guard('web')->logout();

        $secondAttempt = $this->postJson('/patient/login/verify-otp', [
            'login_token' => $user->id,
            'code' => $code,
        ]);

        $secondAttempt->assertStatus(401);
        $this->assertFalse(Auth::guard('web')->check());
    }

    public function test_expired_otp_code_fails(): void
    {
        Mail::fake();

        $user = User::create([
            'email' => 'pacijent-istekao@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => true,
        ]);

        $this->postJson('/patient/login', [
            'email' => 'pacijent-istekao@test.test',
            'password' => 'lozinka123',
        ])->assertOk();

        $code = $this->capturedOtpCode($user);

        $this->travel(6)->minutes();

        $response = $this->postJson('/patient/login/verify-otp', [
            'login_token' => $user->id,
            'code' => $code,
        ]);

        $response->assertStatus(401);
        $this->assertFalse(Auth::guard('web')->check());
    }

    private function capturedOtpCode(User $user): string
    {
        $code = null;
        $email = $user->email;
        $this->assertIsString($email);

        Mail::assertSent(PatientOtpCodeMail::class, function (PatientOtpCodeMail $mail) use ($email, &$code) {
            $code = $mail->code;

            return $mail->hasTo($email);
        });

        $this->assertIsString($code);

        return $code;
    }
}
