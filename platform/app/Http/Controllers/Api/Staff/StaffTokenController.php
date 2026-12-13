<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Domain\Identity\PatientApiTokenService;
use App\Domain\Identity\PatientOtpService;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Tenancy\CrossTenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Token za aplikaciju osoblja ("Termini Staff", ADR-0018). Isti tok kao PatientTokenController
 * (lozinka, pa OTP kad nalog trazi drugi faktor), ali:
 *  - token nosi SAMO sposobnost `staff`, nikad `patient`;
 *  - izdaje se samo korisniku sa bar jednim AKTIVNIM clanstvom u ordinaciji. Nalog bez clanstva
 *    dobija istu poruku kao pogresna lozinka (bez enumeracije ko je osoblje).
 */
final class StaffTokenController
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

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user instanceof User || ! self::isActiveStaff($user)) {
            return $this->rejected();
        }

        if ($user->requiresLoginOtp()) {
            $this->otpService->issue($user);

            return response()->json(['status' => 'otp_required', 'login_token' => $user->id]);
        }

        return $this->issued($user, $data['device_name'] ?? 'NađiTermin Biznis');
    }

    public function verify(Request $request): JsonResponse
    {
        /** @var array{login_token: string, code: string, device_name?: string} $data */
        $data = $request->validate([
            'login_token' => ['required', 'string'],
            'code' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:64'],
        ]);

        $user = User::query()->find($data['login_token']);

        if (! $user instanceof User || ! self::isActiveStaff($user) || ! $this->otpService->verify($user, $data['code'])) {
            return response()->json(['message' => 'Pogresan ili istekao kod.'], 401);
        }

        return $this->issued($user, $data['device_name'] ?? 'NađiTermin Biznis');
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $this->tokenService->revokeCurrent($user);
        }

        return response()->json(['status' => 'revoked']);
    }

    public static function isActiveStaff(User $user): bool
    {
        $today = CarbonImmutable::now()->toDateString();

        return CrossTenantAccess::forUser($user->id, static fn (): bool => OrganizationMembership::query()
            ->where('user_id', $user->id)
            ->where('active_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('active_until')->orWhere('active_until', '>=', $today))
            ->exists());
    }

    private function issued(User $user, string $deviceName): JsonResponse
    {
        $token = $this->tokenService->issue($user, $deviceName, PatientApiTokenService::ABILITY_STAFF);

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
