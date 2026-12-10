<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Models\Location;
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
        return view('public.marketing-optout', ['organization' => $organization->public_name, 'done' => false, 'identity' => $identity, 'bookUrl' => $this->bookUrl($organization)]);
    }

    public function store(Organization $organization, string $identity, TenantContext $tenant, SetsPostgresTenantVariable $variable, MarketingConsentService $consents): View
    {
        if (PatientIdentity::query()->whereKey($identity)->exists()) {
            DB::transaction(function () use ($organization, $identity, $tenant, $variable, $consents): void {
                $variable->set($organization->id);
                $tenant->runFor($organization->id, fn (): int => $consents->revokeAll($identity, 'optout_link'));
            });
        }

        return view('public.marketing-optout', ['organization' => $organization->public_name, 'done' => true, 'identity' => $identity, 'bookUrl' => $this->bookUrl($organization)]);
    }

    /**
     * Javni profil biznisa (zakazivanje). WhatsApp sablon poziva na ponovni termin nema mjesta za zasebnu liniju
     * sa odjavom (izmjena sablona traži novo odobrenje), pa je ova stranica u parametru linka i za zakazivanje i
     * za odjavu: klijent odavde moze oboje.
     */
    private function bookUrl(Organization $organization): ?string
    {
        $slug = Location::withoutTenantScope()
            ->where('organization_id', $organization->id)
            ->where('public_listed', true)
            ->whereNotNull('public_slug')
            ->orderBy('public_slug')
            ->value('public_slug');

        return is_string($slug) && $slug !== '' ? route('public.practice-profile', ['slug' => $slug]) : null;
    }
}
