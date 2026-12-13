<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Scheduling\WaitingRoomBoard;
use App\Models\Location;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

/**
 * TV ekran cekaonice (spec 002 PX-15). Ruta je potpisana (`signed`), bez prijave: link generise
 * osoblje u panelu. Sadržaj je minimizovan: samo inicijali i vrijeme, bez usluge, člana tima i
 * imena (Ustav §7).
 *
 * Tenant kontekst i RLS varijabla se postavljaju u transakciji, isto kao za prijavljenog korisnika
 * (ResolveTenant): appointments ima FORCE ROW LEVEL SECURITY.
 */
final class WaitingRoomScreenController
{
    public function __invoke(string $location, WaitingRoomBoard $boards, TenantContext $tenant, SetsPostgresTenantVariable $variable): View
    {
        // Potpisan link daje pristup i neobjavljenoj lokaciji; RLS bez konteksta vidi samo objavljene, pa se trazi u sistemskom kontekstu.
        $model = CrossTenantAccess::asPlatformAdmin(static fn (): Location => Location::withoutTenantScope()->whereKey($location)->firstOrFail());

        $board = DB::transaction(function () use ($model, $boards, $tenant, $variable): array {
            $variable->set($model->organization_id);

            return $tenant->runFor($model->organization_id, fn (): array => $boards->for($model, withNames: false));
        });

        return view('public.waiting-room-screen', ['board' => $board, 'location' => $model]);
    }
}
