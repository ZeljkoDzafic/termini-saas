<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Availability\ProviderAvailabilityResolver;
use App\Domain\Availability\ResourceAvailabilityResolver;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentRescheduled;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\Location;
use App\Models\Provider;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Premjestanje potvrdjenog termina na drugo vrijeme i/ili drugog stomatologa (spec 002 PX-24,
 * ADR-0019). Isti red `appointments`, jedna transakcija: stara rezervacija se deaktivira, nova se
 * provjeri i upise; svaka greska vraca sve na staro stanje (termin se nikad ne gubi).
 */
final class RescheduleService
{
    public function __construct(
        private readonly AvailabilityEngine $engine,
        private readonly ProviderAvailabilityResolver $providerAvailability,
        private readonly ResourceAvailabilityResolver $resourceAvailability,
        private readonly AuditLogger $auditLogger,
        private readonly CurrentUserContext $currentUser,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @param  string|null  $providerId  null = isti stomatolog
     *
     * @throws AppointmentCannotBeRescheduledException
     * @throws SlotNoLongerAvailableException
     */
    public function reschedule(Appointment $appointment, CarbonImmutable $newStart, ?string $providerId = null): Appointment
    {
        if ($newStart->isPast()) {
            throw AppointmentCannotBeRescheduledException::pastTime();
        }

        [$from, $fromProvider] = DB::transaction(function () use ($appointment, $newStart, $providerId): array {
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AppointmentStatus::Confirmed) {
                throw AppointmentCannotBeRescheduledException::status($locked->status);
            }

            $oldStart = $locked->slot->start;
            $oldEnd = $locked->slot->end;

            if ($oldStart === null || $oldEnd === null) {
                throw AppointmentCannotBeRescheduledException::status($locked->status);
            }

            $newEnd = $newStart->addSeconds((int) $oldStart->diffInSeconds($oldEnd));
            $targetProvider = $providerId ?? $locked->provider_id;
            $location = Location::query()->findOrFail($locked->location_id);
            $service = Service::query()->find($locked->service_id);
            $engagement = $targetProvider !== null ? $this->engagement($targetProvider, $location, $newStart) : null;

            if (! $engagement instanceof ProviderEngagement) {
                throw new SlotNoLongerAvailableException('Stomatolog ne radi na ovoj lokaciji u tom terminu.');
            }

            // Stara rezervacija prestaje da blokira (exclusion constraint vazi samo WHERE active).
            ProviderBusyInterval::query()->where('appointment_id', $locked->id)->where('active', true)->update(['active' => false]);
            AppointmentResource::query()->where('appointment_id', $locked->id)->where('active', true)->update(['active' => false]);

            $window = $this->engine->blockedWindowFor($newStart, $newEnd, $service->buffer_before_min ?? 0, $service->buffer_after_min ?? 0);
            $windowStart = $window->start ?? $newStart;
            $windowEnd = $window->end ?? $newEnd;

            // Radno vrijeme lokacije, zatvaranja i praznici zive u AvailabilityEngine::findSlots(),
            // ne u resolverima ispod: novi termin mora biti slot koji bi engine sam ponudio osoblju
            // (ukljucujuci hitnu rezervu), sa istim pocetkom (nalaz Codex review-a na PR #9).
            if ($service instanceof Service && ! $this->engineOffers($service, $location, $newStart, $engagement->provider_id)) {
                throw new SlotNoLongerAvailableException('Lokacija ne radi u tom terminu.');
            }

            if (! $this->providerAvailability->isAvailable($engagement, $location, $windowStart, $windowEnd)) {
                throw new SlotNoLongerAvailableException('Stomatolog nije slobodan u novom terminu.');
            }

            $capabilities = array_values(array_unique(['chair', ...($service->required_capabilities ?? [])]));
            $resources = [];

            foreach ($capabilities as $capability) {
                $resource = $this->resourceAvailability->availableResourcesFor($location, $capability, $windowStart, $windowEnd)->first();

                if ($resource === null) {
                    throw new SlotNoLongerAvailableException(sprintf('Nema slobodnog resursa "%s" u novom terminu.', $capability));
                }

                $resources[] = $resource;
            }

            try {
                $locked->slot = new TimeRange($newStart, $newEnd);
                $locked->provider_id = $engagement->provider_id;
                $locked->patient_confirmed_at = null;
                $locked->save();

                ProviderBusyInterval::create(['provider_id' => $engagement->provider_id, 'appointment_id' => $locked->id, 'slot' => $window, 'active' => true]);

                foreach ($resources as $resource) {
                    AppointmentResource::create(['appointment_id' => $locked->id, 'resource_id' => $resource->id, 'slot' => $window, 'active' => true]);
                }
            } catch (QueryException $e) {
                if ($e->getCode() === '23P01' || (is_array($e->errorInfo) && ($e->errorInfo[0] ?? null) === '23P01')) {
                    throw new SlotNoLongerAvailableException(previous: $e);
                }

                throw $e;
            }

            return [CarbonImmutable::instance($oldStart), $appointment->provider_id];
        });

        $appointment->refresh();

        $this->auditLogger->record(new AuditEvent(
            action: 'appointment.rescheduled',
            resourceType: 'appointments',
            resourceId: (string) $appointment->id,
            patientIdentityId: $appointment->patient_identity_id,
            purpose: 'scheduling',
            consentGrantId: null,
            result: 'success',
            context: [
                'from' => $from->toIso8601String(),
                'to' => $newStart->toIso8601String(),
                'from_provider' => $fromProvider,
                'to_provider' => $appointment->provider_id,
            ],
            actorUserId: $this->currentUser->id(),
            actingOrganizationId: $this->tenantContext->id() ?? $appointment->organization_id,
        ));

        event(new AppointmentRescheduled((string) $appointment->id, new TimeRange($from, $from->addSeconds((int) $appointment->slot->start?->diffInSeconds($appointment->slot->end))), $appointment->slot));

        return $appointment;
    }

    private function engineOffers(Service $service, Location $location, CarbonImmutable $start, string $providerId): bool
    {
        $provider = Provider::query()->find($providerId);
        $from = $start->subMinutes(max(0, $service->buffer_before_min ?? 0));
        $slots = $this->engine->findSlots($service, $location, $from, $start->addHours(12), includeEmergencyReserved: true, onlyProvider: $provider instanceof Provider ? $provider : null);

        foreach ($slots as $slot) {
            if ($slot->providerId === $providerId && $slot->start->equalTo($start)) {
                return true;
            }
        }

        return false;
    }

    private function engagement(string $providerId, Location $location, CarbonImmutable $on): ?ProviderEngagement
    {
        $day = $on->setTimezone($location->timezone)->toDateString();

        return ProviderEngagement::query()
            ->where('provider_id', $providerId)
            ->where('location_id', $location->id)
            ->where('booking_enabled', true)
            ->where('starts_on', '<=', $day)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $day))
            ->first();
    }
}
