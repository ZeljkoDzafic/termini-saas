<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Tenancy\CrossTenantAccess;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * PX-34: kad `auth.owner_totp_required` trazi, korisnik s aktivnim `owner_admin` clanstvom mora
 * imati TOTP (aplikacija za provjeru). Do podesavanja smije samo na profil (gdje ga ukljucuje) i
 * odjavu; sve ostalo u panelu ordinacije se preusmjerava na profil.
 */
final class RequireOwnerTotp
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! (bool) config('auth.owner_totp_required') || ! $user instanceof User || $user->hasAppAuthentication() || ! $this->isOwner($user)) {
            return $next($request);
        }

        $panel = Filament::getCurrentPanel();
        $allowed = $panel === null ? [] : [$panel->getProfileUrl(), $panel->getLogoutUrl()];

        if (in_array($request->url(), array_filter($allowed), true) || $request->routeIs('filament.*.auth.*')) {
            return $next($request);
        }

        $profile = $panel?->getProfileUrl();

        return redirect()->to(is_string($profile) ? $profile : url('/'));
    }

    private function isOwner(User $user): bool
    {
        $today = CarbonImmutable::now()->toDateString();

        return CrossTenantAccess::forUser($user->id, static fn (): bool => OrganizationMembership::query()
            ->where('user_id', $user->id)
            ->where('role', 'owner_admin')
            ->where('active_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('active_until')->orWhere('active_until', '>=', $today))
            ->exists());
    }
}
