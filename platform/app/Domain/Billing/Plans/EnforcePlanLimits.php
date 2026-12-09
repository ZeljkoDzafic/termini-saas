<?php

declare(strict_types=1);

namespace App\Domain\Billing\Plans;

use App\Enums\PlanLimit;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\ProviderEngagement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tvrda granica plana (P2-03): Eloquent `creating` observer na modelima koje plan broji. Svaki put
 * kreiranja (panel, javno zakazivanje, API, servisi) prolazi ovdje, pa se ogranicenje ne moze
 * zaobici jednom zaboravljenom provjerom u kontroleru. Panel dodatno prije snimanja pokazuje
 * prijateljsku poruku (App\Filament\Practice\Support\GuardsPlanLimit); ovo je zadnja linija.
 *
 * Novi angazman ISTOG pruzaoca (druga lokacija) ne povecava broj clanova tima.
 */
final class EnforcePlanLimits
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * @throws PlanLimitExceededException
     */
    public function creating(Model $model): void
    {
        if ($model instanceof Location) {
            $this->entitlements->assertCanAdd($model->organization_id, PlanLimit::Locations);

            return;
        }

        if ($model instanceof ProviderEngagement) {
            if (! $this->entitlements->providerIsCounted($model->organization_id, $model->provider_id)) {
                $this->entitlements->assertCanAdd($model->organization_id, PlanLimit::Staff);
            }

            return;
        }

        if ($model instanceof Appointment) {
            $start = $model->slot->start;

            $this->entitlements->assertCanAdd($model->organization_id, PlanLimit::AppointmentsPerMonth, $start instanceof CarbonImmutable ? $start : null);
        }
    }
}
