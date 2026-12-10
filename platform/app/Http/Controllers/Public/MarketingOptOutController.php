<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

/**
 * Odjava od marketinskih poruka biznisa iz linka u poruci (potpisan, vidi MarketingOptOutLink). GET samo
 * prikazuje potvrdu, POST opoziva SVE marketinske pristanke klijenta kod tog biznisa (jedan klik). Ishod je
 * isti ako pristanka nema (idempotentno), pa link ne otkriva nista o klijentu.
 */
final class MarketingOptOutController
{
    public function show(Organization $organization, string $identity): View
    {
        return view('public.marketing-optout', ['organization' => $organization->public_name, 'done' => false, 'identity' => $identity]);
    }

    public function store(Organization $organization, string $identity, TenantContext $tenant, SetsPostgresTenantVariable $variable, MarketingConsentService $consents): View
    {
        if (PatientIdentity::query()->whereKey($identity)->exists()) {
            DB::transaction(function () use ($organization, $identity, $tenant, $variable, $consents): void {
                $variable->set($organization->id);
                $tenant->runFor($organization->id, fn (): int => $consents->revokeAll($identity, 'optout_link'));
            });
        }

        return view('public.marketing-optout', ['organization' => $organization->public_name, 'done' => true, 'identity' => $identity]);
    }
}
