<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Tenancy\CrossTenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /staff/engagements` — u kojim ordinacijama i lokacijama korisnik radi (ADR-0018).
 *
 * Jedini endpoint u ovom sloju BEZ `organization_id` parametra, i to je nuzno: klijent ga zove
 * PRVI, prije nego uopste zna koje organizacije postoje za njega. Zato ne prolazi kroz
 * ResolveApiTenant nego sam filtrira po AKTIVNIM clanstvima prijavljenog korisnika.
 *
 * Vraca samo administrativne podatke (naziv ordinacije, lokacije) — nijedan klinicki podatak i
 * nijedan podatak pacijenta.
 */
final class StaffEngagementController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $today = CarbonImmutable::now()->toDateString();

        /** @var list<OrganizationMembership> $memberships */
        $memberships = CrossTenantAccess::forUser($user->id, static fn (): array => OrganizationMembership::query()
            ->with('organization')
            ->where('user_id', $user->id)
            ->where('active_from', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('active_until')->orWhere('active_until', '>=', $today);
            })
            ->get()
            ->all());

        $data = [];

        foreach ($memberships as $membership) {
            $organization = $membership->organization;

            if ($organization === null) {
                continue;
            }

            $data[] = [
                'organization_id' => $organization->id,
                'name' => $organization->public_name ?? $organization->legal_name,
                'role' => $membership->role,
                'country_code' => $organization->country_code,
            ];
        }

        return response()->json(['data' => $data]);
    }
}
