<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\CalendarSync\CalendarSyncException;
use App\Domain\CalendarSync\CalendarSyncFeature;
use App\Domain\CalendarSync\GoogleOAuth;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Povezivanje Google kalendara pruzaoca (OAuth). Dostupno samo kad je funkcija ukljucena (flag +
 * kredencijali), inace 404. Samo vlasnik biznisa u kojem pruzalac radi; callback provjerava da je
 * state izdat TOM korisniku (CSRF) i da jos ima pravo.
 */
final class CalendarGoogleOAuthController
{
    public function __construct(
        private readonly GoogleOAuth $oauth,
        private readonly TenantMembershipChecker $membership,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function connect(Request $request, string $organization, string $provider): RedirectResponse
    {
        abort_unless(CalendarSyncFeature::googleEnabled(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->isOwner($user, $organization), 403);

        return redirect()->away($this->oauth->authorizationUrl($organization, $provider, (string) $user->id));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(CalendarSyncFeature::googleEnabled(), 404);
        $user = $request->user();
        $state = is_string($request->query('state')) ? $this->oauth->parseState((string) $request->query('state')) : null;
        $code = $request->query('code');

        abort_unless($user instanceof User && $state !== null && $state['user'] === (string) $user->id && $this->isOwner($user, $state['organization']), 403);

        $ok = is_string($code) && $code !== '' && $this->link($state['organization'], $state['provider'], $code);

        return redirect('/practice')->with('calendar_google', $ok ? 'connected' : 'failed');
    }

    private function link(string $organizationId, string $providerId, string $code): bool
    {
        try {
            DB::transaction(function () use ($organizationId, $providerId, $code): void {
                $this->variable->set($organizationId);
                $this->tenant->runFor($organizationId, function () use ($organizationId, $providerId, $code): void {
                    // Pruzalac mora raditi u ovom biznisu (angazman), inace se ne povezuje.
                    $works = ProviderEngagement::query()->where('provider_id', $providerId)->exists();
                    abort_unless($works && Provider::query()->whereKey($providerId)->exists(), 404);

                    $this->oauth->connect($organizationId, $providerId, $code);
                });
            });
        } catch (CalendarSyncException) {
            return false;
        }

        return true;
    }

    private function isOwner(User $user, string $organizationId): bool
    {
        return in_array(Role::OwnerAdmin, $this->membership->activeRoles($user, $organizationId), true);
    }
}
