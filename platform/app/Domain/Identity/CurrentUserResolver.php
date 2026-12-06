<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Rezolvuje autentikovanog korisnika za tekući request.
 *
 * Red pokušaja:
 *   1. Laravel "web" guard (T401 — pravi login, `App\Models\User` implementira Authenticatable) —
 *      autoritativan izvor za sve HTTP zahtjeve koji prolaze kroz sesijski guard (Filament paneli,
 *      buduci portal);
 *   2. request attribute "authenticated_user_id" — eksplicitna injekcija bez pune sesije, i dalje
 *      korišteno u testovima (vidi Tests\Feature\Authorization\Support\AuthStubMiddleware) da HTTP
 *      sloj tenant izolacije ne zavisi od punog login toka;
 *   3. session "user_id" — stariji placeholder, zadržan radi kompatibilnosti dok se ne potvrdi da
 *      ništa više na njega ne oslanja.
 */
final class CurrentUserResolver
{
    public function resolve(Request $request): ?User
    {
        /** @var User|null $guardUser */
        $guardUser = Auth::guard('web')->user();

        if ($guardUser instanceof User) {
            return $guardUser;
        }

        $userId = $request->attributes->get('authenticated_user_id');

        if (! is_string($userId) || $userId === '') {
            $userId = $request->hasSession() ? $request->session()->get('user_id') : null;
        }

        if (! is_string($userId) || $userId === '') {
            return null;
        }

        return User::query()->find($userId);
    }
}
