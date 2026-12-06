<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization\Support;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * T401 (login/OTP/MFA) jos ne postoji (vidi App\Domain\Identity\CurrentUserContext) — testovi
 * kroz HTTP sloj zato simuliraju "autentikovanog korisnika" preko request atributa
 * "authenticated_user_id" (prvi prioritet u CurrentUserResolver::resolve, ISPRED sesije), ne
 * preko Laravel Auth guarda koji User model trenutno ne podrzava.
 *
 * Ovo je KLASA, a ne Closure, iz konkretnog razloga: Illuminate\Routing\Route pokusava svaki
 * unos iz middleware niza pretvoriti u string (Route.php::1083), pa Closure baca
 * "Object of class Closure could not be converted to string". Class-string je podrzan.
 *
 * Namjerno NIJE u app/Http/Middleware — ovo je zamjena za nepostojeci auth sloj u testovima,
 * ne stvarno autorizaciono pravilo aplikacije.
 */
final class AuthStubMiddleware
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->header('X-Test-User-Id');

        if (is_string($userId) && $userId !== '') {
            $request->attributes->set('authenticated_user_id', $userId);
        }

        return $next($request);
    }
}
