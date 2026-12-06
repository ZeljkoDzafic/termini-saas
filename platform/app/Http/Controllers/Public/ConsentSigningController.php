<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Clinical\Consent\TreatmentConsentService;
use App\Models\Location;
use App\Models\Organization;
use App\Models\TreatmentConsent;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Potpis saglasnosti prstom (spec 002 PX-17): potpisan link (24 h) otvoren na tabletu u
 * ordinaciji ili na telefonu pacijenta. Stranica prikazuje samo ordinaciju, naslov i tekst
 * saglasnosti; ime pacijenta potpisnik sam upisuje.
 */
final class ConsentSigningController
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function show(Request $request, string $organization, string $consent): View
    {
        $org = Organization::query()->whereKey($organization)->firstOrFail();

        $record = DB::transaction(function () use ($org, $consent): TreatmentConsent {
            $this->variable->set($org->id);

            return $this->tenant->runFor($org->id, fn (): TreatmentConsent => TreatmentConsent::query()->whereKey($consent)->firstOrFail());
        });

        $timezone = Location::withoutTenantScope()->where('organization_id', $org->id)->value('timezone');

        return view('public.consent-sign', [
            'timezone' => is_string($timezone) ? $timezone : 'Europe/Sarajevo',
            'practice' => $org->public_name,
            'consent' => $record,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, string $organization, string $consent, TreatmentConsentService $service): RedirectResponse
    {
        $request->validate([
            'signer_name' => ['required', 'string', 'min:3', 'max:120'],
            'signature' => ['required', 'string', 'max:600000'],
            'agree' => ['accepted'],
        ]);

        try {
            $service->sign($organization, $consent, $request->string('signer_name')->toString(), $request->string('signature')->toString());
        } catch (InvalidArgumentException) {
            return redirect()->to($request->fullUrl())->withErrors(['signature' => __('ui.consent_invalid_signature')]);
        } catch (RuntimeException) {
            // Vec potpisano: prikaz potvrde.
        }

        return redirect()->to($request->fullUrl());
    }
}
