<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\LocationClosure;
use App\Support\Tenancy\RunsInTenant;
use Illuminate\Support\Collection;

/**
 * T1004/AVAILABILITY-CLOSURES.md "Reschedule workflow" korak 1: lista SVIH potvrdjenih termina
 * pogodjenih zatvaranjem (pacijent, usluga, vrijeme, stomatolog), da osoblje moze donijeti
 * eksplicitnu odluku po terminu prije nego se zatvaranje objavi.
 *
 * Namjerno gleda SAMO status 'confirmed' — ADR-0011 govori eksplicitno o "postojecim POTVRDJENIM
 * terminima"; 'requested'/'held' termini nisu jos obecanje pacijentu na koje se ovo pravilo odnosi
 * (INDIRECT zahtjev koji istekne ili se odbije jednostavno ne postaje potvrdjen — ADR-0005).
 *
 * withoutTenantScope() sa eksplicitnim organization_id/location_id filterom: ClosureService vec
 * radi bez tenant konteksta (zatvaranja su javna), pa i ovaj analyzer mora raditi nezavisno od
 * toga da li je TenantContext trenutno postavljen na organizaciju zatvaranja.
 */
final class ClosureImpactAnalyzer
{
    /**
     * @return Collection<int, Appointment>
     */
    public function impactedAppointments(LocationClosure $closure): Collection
    {
        $period = $closure->period;

        // Pod produkcijskom DB ulogom `appointments` su pod RLS-om biznisa: citanje ide u kontekstu biznisa zatvaranja.
        /** @var Collection<int, Appointment> $impacted */
        $impacted = RunsInTenant::run($closure->organization_id, static fn (): Collection => Appointment::withoutTenantScope()
            ->where('organization_id', $closure->organization_id)
            ->when(
                $closure->location_id !== null,
                fn ($query) => $query->where('location_id', $closure->location_id),
            )
            ->where('status', AppointmentStatus::Confirmed)
            ->get()
            ->filter(fn (Appointment $appointment): bool => ! IntervalSet::of($appointment->slot)
                ->intersect(IntervalSet::of($period))
                ->isEmpty())
            ->values());

        return $impacted;
    }
}
