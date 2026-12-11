<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentImpactedByClosure;
use App\Events\AppointmentRescheduled;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\NotificationLog;
use App\Models\ProviderBusyInterval;
use App\Models\Service;
use App\Support\Database\Values\TimeRange;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ADR-0011 / AVAILABILITY-CLOSURES.md "Reschedule workflow" korak 2-3: kritican dio Zatvaranje-nikad-
 * tiho-ne-otkazuje pravila. Termin koji je pogodjen zatvaranjem/odsustvom NIKAD ne mijenja status
 * bez eksplicitne, imenovane odluke ovdje — nema "tihog" puta koji zaobilazi ovu klasu i direktno
 * mijenja appointments.status na 'cancelled'.
 *
 * Rezolucija se primjenjuje SAMO na potvrdjene termine (isti razlog kao ClosureImpactAnalyzer);
 * pokusaj nad terminom koji nije 'confirmed' baca InvalidArgumentException umjesto da tiho
 * (ne)uradi nesto neocekivano.
 */
final class RescheduleWorkflow
{
    /**
     * @param  array<string, mixed>  $payload  ProposeReschedule: ['new_slot' => TimeRange].
     *                                         ReassignProvider: ['provider_id' => string].
     *                                         CancelWithNotice: [] (nije potreban payload).
     */
    public function resolve(Appointment $appointment, AppointmentImpactResolution $resolution, array $payload = []): Appointment
    {
        if ($appointment->status !== AppointmentStatus::Confirmed) {
            throw new InvalidArgumentException(sprintf(
                'RescheduleWorkflow rjesava samo potvrdjene termine (appointment %s ima status %s).',
                $appointment->id,
                $appointment->status->value,
            ));
        }

        DB::transaction(function () use ($appointment, $resolution, $payload): void {
            match ($resolution) {
                AppointmentImpactResolution::ProposeReschedule => $this->applyReschedule($appointment, $payload),
                AppointmentImpactResolution::ReassignProvider => $this->applyReassignment($appointment, $payload),
                AppointmentImpactResolution::CancelWithNotice => $this->applyCancellation($appointment),
            };

            // AVAILABILITY-CLOSURES.md korak 3: obavjestenje pacijentu je OBAVEZNO u sva tri
            // ishoda — upisujemo samo metapodatak o slanju (notification_log), bez sadrzaja
            // poruke, isto pravilo kao AGENTS.md #7 i NotificationLog model.
            $this->recordNotification($appointment, $resolution);
        });

        event(new AppointmentImpactedByClosure((string) $appointment->id, $resolution->value));

        return $appointment->fresh() ?? $appointment;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyReschedule(Appointment $appointment, array $payload): void
    {
        if (! ($payload['new_slot'] ?? null) instanceof TimeRange) {
            throw new InvalidArgumentException("ProposeReschedule zahtijeva payload['new_slot'] tipa TimeRange.");
        }

        /** @var TimeRange $newSlot */
        $newSlot = $payload['new_slot'];
        $oldSlot = $appointment->slot;

        $appointment->slot = $newSlot;
        $appointment->save();

        $this->deactivateBusyIntervalsAndResources($appointment);
        $this->reactivateAt($appointment, $newSlot);

        event(new AppointmentRescheduled((string) $appointment->id, $oldSlot, $newSlot));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyReassignment(Appointment $appointment, array $payload): void
    {
        $newProviderId = $payload['provider_id'] ?? null;

        if (! is_string($newProviderId) || $newProviderId === '') {
            throw new InvalidArgumentException("ReassignProvider zahtijeva payload['provider_id'].");
        }

        $slot = $appointment->slot;

        $this->deactivateBusyIntervalsAndResources($appointment, deactivateResources: false);

        $appointment->provider_id = $newProviderId;
        $appointment->save();

        if ($slot->start !== null && $slot->end !== null) {
            foreach ($this->busyWindows($appointment, $slot) as $window) {
                ProviderBusyInterval::create([
                    'provider_id' => $newProviderId,
                    'appointment_id' => $appointment->id,
                    'slot' => $window,
                    'active' => true,
                ]);
            }
        }
    }

    private function applyCancellation(Appointment $appointment): void
    {
        $appointment->status = AppointmentStatus::Cancelled;
        $appointment->save();

        $this->deactivateBusyIntervalsAndResources($appointment);

        event(new AppointmentCancelled((string) $appointment->id, 'location_closure_or_absence'));
    }

    /**
     * Zauzece osoblja za termin u datom slotu: usluga sa fazama (ADR T-0001 korak 3) zauzima osoblje samo u aktivnim
     * fazama, ostalo jedan blok (bez buffera, kao i ranije u ovom workflow-u).
     *
     * @return list<TimeRange>
     */
    private function busyWindows(Appointment $appointment, TimeRange $slot): array
    {
        $service = $appointment->service_id !== null ? Service::query()->find($appointment->service_id) : null;

        if ($service instanceof Service && $slot->start !== null && $slot->end !== null) {
            return PhasePlan::providerWindowsFor($service, $slot->start, $slot->end, 0, 0);
        }

        return [$slot];
    }

    private function deactivateBusyIntervalsAndResources(Appointment $appointment, bool $deactivateResources = true): void
    {
        ProviderBusyInterval::query()
            ->where('appointment_id', $appointment->id)
            ->where('active', true)
            ->update(['active' => false]);

        if ($deactivateResources) {
            AppointmentResource::query()
                ->where('appointment_id', $appointment->id)
                ->where('active', true)
                ->update(['active' => false]);
        }
    }

    private function reactivateAt(Appointment $appointment, TimeRange $slot): void
    {
        if ($appointment->provider_id !== null && $slot->start !== null && $slot->end !== null) {
            foreach ($this->busyWindows($appointment, $slot) as $window) {
                ProviderBusyInterval::create([
                    'provider_id' => $appointment->provider_id,
                    'appointment_id' => $appointment->id,
                    'slot' => $window,
                    'active' => true,
                ]);
            }
        }

        // Napomena: resurse (stolica/oprema) za novi slot RescheduleWorkflow namjerno ne
        // rezervise ovdje jer je to odgovornost booking transakcije sa punom provjerom
        // dostupnosti (Scheduling\BookingService, Ustav §5) — ovaj workflow samo garantuje da
        // pacijent nije tiho otkazan i da je izvrsena eksplicitna odluka; staff UI naknadno zove
        // BookingService::confirmRequested() ili ekvivalent da rezervise resurse na novom slotu
        // ako je potrebno.
    }

    private function recordNotification(Appointment $appointment, AppointmentImpactResolution $resolution): void
    {
        NotificationLog::create([
            'organization_id' => $appointment->organization_id,
            'patient_identity_id' => $appointment->patient_identity_id,
            'channel' => NotificationChannel::Sms,
            'template_key' => 'closure_impact_'.$resolution->value,
            'status' => 'queued',
        ]);
    }
}
