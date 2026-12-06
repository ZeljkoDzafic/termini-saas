<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization\Support;

/**
 * T401 (login/OTP/MFA) jos ne postoji (vidi App\Domain\Identity\CurrentUserContext) — testovi
 * kroz HTTP sloj zato simuliraju "autentikovanog korisnika" preko request atributa
 * "authenticated_user_id" (prvi prioritet u CurrentUserResolver::resolve, ISPRED sesije), ne
 * preko Laravel Auth guarda koji User model trenutno ne podrzava.
 *
 * Vraca CLASS-STRING, ne Closure: Illuminate\Routing\Route pokusava svaki unos iz middleware
 * niza pretvoriti u string, pa Closure baca "Object of class Closure could not be converted to
 * string". Implementacija je u AuthStubMiddleware.
 */
trait InteractsWithTenantHttp
{
    /**
     * @return class-string<AuthStubMiddleware>
     */
    protected function authStubMiddleware(): string
    {
        return AuthStubMiddleware::class;
    }

    /**
     * @return array<string, string>
     */
    protected function tenantHeaders(string $organizationId, string $userId): array
    {
        return [
            'X-Organization-Id' => $organizationId,
            'X-Test-User-Id' => $userId,
        ];
    }
}
