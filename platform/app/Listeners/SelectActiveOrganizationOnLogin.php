<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Tenancy\CrossTenantAccess;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Carbon;

/**
 * T401/T004: nakon prijave, `TenantResolver` čita aktivnu organizaciju iz sesije
 * ("active_organization_id") kad nema route/header/subdomena signala — Filament paneli se
 * oslanjaju upravo na taj put. Ovaj listener bira PRVO aktivno članstvo korisnika kao default.
 *
 * Namjerno pojednostavljeno za MVP: korisnik sa članstvom u više ordinacija dobija prvu (po
 * `active_from`) — pravi prebacivač organizacije (UI za promjenu aktivne ordinacije) nije
 * implementiran, ovo nije tihi silent-fail nego dokumentovano ograničenje (vidi tasks.md T005).
 */
final class SelectActiveOrganizationOnLogin
{
    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $today = Carbon::now()->toDateString();

        $userId = $event->user->id;

        // Prijava cita clanstva prije ikakvog konteksta biznisa: RLS `user_own_read` (termini.user_id) dopusta samo vlastita.
        $organizationId = CrossTenantAccess::forUser($userId, static fn (): mixed => OrganizationMembership::query()
            ->where('user_id', $userId)
            ->where('active_from', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('active_until')->orWhere('active_until', '>=', $today);
            })
            ->orderBy('active_from')
            ->value('organization_id'));

        if (is_string($organizationId)) {
            session(['active_organization_id' => $organizationId]);
        }
    }
}
