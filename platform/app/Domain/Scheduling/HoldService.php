<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Availability\ProviderAvailabilityResolver;
use App\Domain\Availability\ResourceAvailabilityResolver;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\Location;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * ARCHITECTURE.md "Zakazivanje": izmedju izbora slota i potvrde ordinacije, sistem drzi
 * PRIVREMENI hold (podrazumijevano {@see self::HOLD_MINUTES} minuta) koji rezervise resurse tako
 * da se slot ne "ukrade" dok pacijent zavrsava tok. `appointments.status = 'held'` je vec
 * predvidjen enum-om (AppointmentStatus::Held) bas za ovu svrhu.
 *
 * `appointments` nema kolonu `expires_at` (schema.sql sekcija 06) — istek se racuna iz
 * `created_at + HOLD_MINUTES`, sto je dovoljno za MVP jer hold nikad ne mijenja created_at.
 * Prava (queue-bazirana) automatska revokacija isteklih hold-ova bi bila zaseban scheduled job;
 * ovaj servis izlaze {@see self::releaseExpired()} koji taj job moze pozivati periodicno.
 */
final class HoldService
{
    public const int HOLD_MINUTES = 10;

    public function __construct(
        private readonly AvailabilityEngine $engine,
        private readonly ProviderAvailabilityResolver $providerAvailability,
        private readonly ResourceAvailabilityResolver $resourceAvailability,
    ) {}

    public function hold(
        Service $service,
        Location $location,
        ProviderEngagement $engagement,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?string $patientIdentityId = null,
        string $source = 'patient_portal',
    ): Appointment {
        // buffer_before_min/buffer_after_min DB default je 0, ali Eloquent::create() ne osvjezava
        // model tim defaultom u memoriji — ?? 0 pokriva Service kreiran bez eksplicitnih vrijednosti.
        $blockedWindow = $this->engine->blockedWindowFor($start, $end, $service->buffer_before_min ?? 0, $service->buffer_after_min ?? 0);
        // required_capabilities DB default je '[]'::jsonb, ali Eloquent::create() ne osvjezava
        // model tim defaultom u memoriji — ?? [] pokriva Service kreiran bez eksplicitne vrijednosti.
        $requiredCapabilities = array_values(array_unique(['chair', ...($service->required_capabilities ?? [])]));

        return DB::transaction(function () use ($service, $location, $engagement, $start, $end, $patientIdentityId, $source, $blockedWindow, $requiredCapabilities): Appointment {
            if (! $this->providerAvailability->isAvailable($engagement, $location, $blockedWindow->start ?? $start, $blockedWindow->end ?? $end)) {
                throw new SlotNoLongerAvailableException('Pruzalac vise nije dostupan u trazenom terminu.');
            }

            $reservedResources = [];

            foreach ($requiredCapabilities as $capability) {
                $resource = $this->resourceAvailability
                    ->availableResourcesFor($location, $capability, $blockedWindow->start ?? $start, $blockedWindow->end ?? $end)
                    ->first();

                if ($resource === null) {
                    throw new SlotNoLongerAvailableException(sprintf('Nema slobodnog resursa za sposobnost "%s" u trazenom terminu.', $capability));
                }

                $reservedResources[] = $resource;
            }

            try {
                $hold = Appointment::create([
                    'organization_id' => $location->organization_id,
                    'location_id' => $location->id,
                    'patient_identity_id' => $patientIdentityId,
                    'provider_id' => $engagement->provider_id,
                    'service_id' => $service->id,
                    'slot' => new TimeRange($start, $end),
                    'status' => AppointmentStatus::Held,
                    'source' => $source,
                ]);

                ProviderBusyInterval::create([
                    'provider_id' => $engagement->provider_id,
                    'appointment_id' => $hold->id,
                    'slot' => $blockedWindow,
                    'active' => true,
                ]);

                foreach ($reservedResources as $resource) {
                    AppointmentResource::create([
                        'appointment_id' => $hold->id,
                        'resource_id' => $resource->id,
                        'slot' => $blockedWindow,
                        'active' => true,
                    ]);
                }
            } catch (QueryException $e) {
                if ($this->isExclusionViolation($e)) {
                    throw new SlotNoLongerAvailableException(previous: $e);
                }

                throw $e;
            }

            return $hold;
        });
    }

    public function isExpired(Appointment $hold): bool
    {
        // created_at je NOT NULL na appointments (schema.sql sekcija 06) — uvijek postavljen.
        return $hold->status === AppointmentStatus::Held
            && $hold->created_at->addMinutes(self::HOLD_MINUTES)->isPast();
    }

    /**
     * Oslobadja hold: deaktivira rezervisane resurse/zauzece i vraca termin na 'cancelled' — hold
     * koji nikad nije potvrdjen ne smije ostati vjecno "zauzet" u availability racunu.
     */
    public function release(Appointment $hold): void
    {
        if ($hold->status !== AppointmentStatus::Held) {
            return;
        }

        DB::transaction(function () use ($hold): void {
            $hold->status = AppointmentStatus::Cancelled;
            $hold->save();

            ProviderBusyInterval::query()
                ->where('appointment_id', $hold->id)
                ->where('active', true)
                ->update(['active' => false]);

            AppointmentResource::query()
                ->where('appointment_id', $hold->id)
                ->where('active', true)
                ->update(['active' => false]);
        });
    }

    /**
     * Oslobadja sve istekle hold-ove za datu organizaciju — poziva ga scheduled job (van dosega
     * ovog zadatka, koji ne dira app/Console). Vraca broj oslobodjenih hold-ova.
     */
    public function releaseExpired(string $organizationId): int
    {
        $expiredBefore = CarbonImmutable::now()->subMinutes(self::HOLD_MINUTES);

        $holds = Appointment::query()
            ->where('organization_id', $organizationId)
            ->where('status', AppointmentStatus::Held)
            ->where('created_at', '<', $expiredBefore)
            // Termin koji ceka uplatu depozita ima vlastiti rok (DepositService::expireDue), ne 10 minuta.
            ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('appointment_deposits')->whereColumn('appointment_deposits.appointment_id', 'appointments.id'))
            ->get();

        foreach ($holds as $hold) {
            $this->release($hold);
        }

        return $holds->count();
    }

    private function isExclusionViolation(QueryException $e): bool
    {
        if ($e->getCode() === '23P01') {
            return true;
        }

        $errorInfo = $e->errorInfo ?? null;

        return is_array($errorInfo) && ($errorInfo[0] ?? null) === '23P01';
    }
}
