<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Identity\PatientOtpService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * T401: pacijentski login preko istog `users` naloga kao osoblje (session guard "web", vidi
 * config/auth.php), sa opcionim OTP korakom nakon lozinke. Namjerno sesijski (Auth::login na
 * kraju), ne stateless token — routes/web.php, ne routes/api.php (koji je za bez-stanja JSON
 * ugovore).
 *
 * OTP okidac: `users.mfa_required` (ista kolona kao za osoblje). Acceptance (tasks.md T401): "MFA
 * je dostupno opciono za pacijenta, obavezno samo za privilegovane osobljske uloge" — default
 * `false` znaci vecina pacijenata preskace OTP korak, dok eksplicitno postavljen `true` (bilo za
 * osoblje bilo za pacijenta koji je to zatrazio) uvijek trazi drugi korak. Nema posebne "patient"
 * role (App\Support\Authorization\Role) niti organization_memberships reda za cist pacijentski
 * nalog — provjereno u istrazivanju prije gradnje ovog kontrolera.
 *
 * Handoff izmedju login() i verifyOtp() je NAMJERNO bez-stanja (login_token = user id vracen u
 * odgovoru), ne PHP sesija: sesija bi zahtijevala da klijent nosi cookie izmedju dva poziva, sto
 * je krhko za API klijente (i dodatan izvor session-fixation brige za neuspio/napusten OTP korak).
 * login_token sam po sebi NIJE tajna (samo identifikuje ko zavrsava OTP, isto informativno kao
 * email) — stvarna tajna ostaje OTP kod, hashovan i kratkotrajan u PatientOtpService.
 */
final class PatientAuthController extends Controller
{
    public function __construct(private readonly PatientOtpService $otpService) {}

    public function login(Request $request): JsonResponse
    {
        /** @var array{email: string, password: string} $credentials */
        $credentials = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->validate($credentials)) {
            return response()->json(['message' => 'Pogresan email ili lozinka.'], 401);
        }

        /** @var User|null $user */
        $user = User::query()->where('email', $credentials['email'])->first();

        if ($user === null) {
            return response()->json(['message' => 'Pogresan email ili lozinka.'], 401);
        }

        if (! $user->requiresLoginOtp()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return response()->json(['status' => 'authenticated']);
        }

        $this->otpService->issue($user);

        return response()->json(['status' => 'otp_required', 'login_token' => $user->id]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        /** @var array{login_token: string, code: string} $data */
        $data = $request->validate([
            'login_token' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        /** @var User|null $user */
        $user = User::query()->find($data['login_token']);

        if ($user === null || ! $this->otpService->verify($user, $data['code'])) {
            return response()->json(['message' => 'Pogresan ili istekao kod.'], 401);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json(['status' => 'authenticated']);
    }

    /**
     * Odjava iz pacijentskog portala (ranije inline Closure u routes/web.php — premjesteno ovdje
     * da cijeli sesijski tok pacijenta, prijava i odjava, stoji na jednom mjestu).
     *
     * Sva tri koraka su obavezna i idu ovim redom: `logout()` zaboravlja korisnika u guardu,
     * `invalidate()` unistava sesiju na serveru (bez toga ostaje validan session id sa praznim
     * korisnikom), a `regenerateToken()` daje svjez CSRF token stranici na koju se preusmjerava
     * (bez toga prvi POST sa login stranice vraca 419).
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('patient.login-page');
    }
}
