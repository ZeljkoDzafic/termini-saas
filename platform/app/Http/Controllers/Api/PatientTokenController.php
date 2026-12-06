<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Identity\PatientApiTokenService;
use App\Domain\Identity\PatientOtpService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Izdavanje i opoziv API tokena za mobilnog klijenta (ADR-0017).
 *
 * Tok je ISTI kao web prijava i namjerno dijeli servise sa PatientAuthController-om — token je
 * samo drugaciji NACIN da se nosi vec dokazana prijava, ne slabiji put do nje:
 *   POST /api/patient/token        {email, password, device_name} -> token ILI otp_required
 *   POST /api/patient/token/verify {login_token, code, device_name} -> token
 *   DELETE /api/patient/token      (auth:sanctum) -> odjava ovog uredjaja
 *
 * SIGURNOSNE GRANICE:
 *  - token se NIKAD ne izdaje prije nego je drugi faktor zadovoljen kad ga nalog trazi;
 *  - ista poruka za nepostojeci email i pogresnu lozinku (nema enumeracije naloga);
 *  - rute nose `throttle:patient-login` — isti limiter kao web prijava, jer gadjaju ISTU
 *    `users` tabelu (kljuc email+IP, vidi AppServiceProvider);
 *  - plaintext token je u odgovoru i nigdje vise: ne loguje se i u bazi je hash.
 */
final class PatientTokenController
{
    public function __construct(
        private readonly PatientOtpService $otpService,
        private readonly PatientApiTokenService $tokenService,
    ) {}

    public function store(Request $request): JsonResponse
    {
        /** @var array{email: string, password: string, device_name?: string} $data */
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:64'],
        ]);

        if (! Auth::guard('web')->validate(['email' => $data['email'], 'password' => $data['password']])) {
            return $this->rejected();
        }

        /** @var User|null $user */
        $user = User::query()->where('email', $data['email'])->first();

        if ($user === null) {
            return $this->rejected();
        }

        if ($user->requiresLoginOtp()) {
            $this->otpService->issue($user);

            return response()->json(['status' => 'otp_required', 'login_token' => $user->id]);
        }

        return $this->issued($user, $data['device_name'] ?? 'mobile');
    }

    public function verify(Request $request): JsonResponse
    {
        /** @var array{login_token: string, code: string, device_name?: string} $data */
        $data = $request->validate([
            'login_token' => ['required', 'string'],
            'code' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:64'],
        ]);

        /** @var User|null $user */
        $user = User::query()->find($data['login_token']);

        if ($user === null || ! $this->otpService->verify($user, $data['code'])) {
            return response()->json(['message' => 'Pogresan ili istekao kod.'], 401);
        }

        return $this->issued($user, $data['device_name'] ?? 'mobile');
    }

    /**
     * Odjava ovog uredjaja. Ostali uredjaji istog pacijenta ostaju prijavljeni — to je i poenta
     * token-po-uredjaju modela (ADR-0017).
     */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $this->tokenService->revokeCurrent($user);
        }

        return response()->json(['status' => 'revoked']);
    }

    private function issued(User $user, string $deviceName): JsonResponse
    {
        $token = $this->tokenService->issue($user, $deviceName);

        return response()->json([
            'status' => 'authenticated',
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ]);
    }

    private function rejected(): JsonResponse
    {
        return response()->json(['message' => 'Pogresan email ili lozinka.'], 401);
    }
}
