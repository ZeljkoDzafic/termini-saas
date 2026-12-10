<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\OnlineMeetings\MeetingLinkResolver;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * Termini u portalu pacijenta (spec 002 UX-06 / PX-07): otkaz do roka lokacije i ICS za kalendar
 * telefona. Pacijent je globalni identitet, pa se citanje radi bez tenant scope-a, ali UVIJEK uz
 * filter po `patient_identity_id` prijavljenog pacijenta (isti obrazac kao PatientPortal).
 */
final class PatientPortalAppointments
{
    public function __construct(
        private readonly CancellationService $cancellations,
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function find(PatientIdentity $patient, string $appointmentId): ?Appointment
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $appointmentId) !== 1) {
            return null;
        }

        // `appointments` je pod RLS-om: bez politike `patient_own_read` (CrossTenantAccess::forPatient) bi ovo pod
        // produkcijskom DB rolom vratilo 0 redova.
        $appointment = CrossTenantAccess::forPatient($patient->id, static fn (): ?Appointment => Appointment::withoutTenantScope()
            ->with(['location' => static function (Relation $query): void {
                $query->withoutGlobalScope('tenant');
            }, 'organization'])
            ->whereKey($appointmentId)
            ->where('patient_identity_id', $patient->id)
            ->first());

        return $appointment instanceof Appointment ? $appointment : null;
    }

    /**
     * Do kada pacijent smije sam otkazati, ili null ako termin vise nije otkaziv online.
     */
    public static function cancelDeadline(Appointment $appointment): ?CarbonImmutable
    {
        $start = $appointment->slot->start;

        if ($start === null || ! in_array($appointment->status, [AppointmentStatus::Requested, AppointmentStatus::Confirmed], true)) {
            return null;
        }

        // Biznis moze iskljuciti samostalni otkaz (klijent tada zove biznis).
        if ($appointment->location instanceof Location && ! $appointment->location->patient_self_cancel) {
            return null;
        }

        $hours = $appointment->location instanceof Location ? $appointment->location->patient_cancel_notice_hours : 24;

        return CarbonImmutable::instance($start)->subHours($hours);
    }

    public static function canCancel(Appointment $appointment): bool
    {
        $deadline = self::cancelDeadline($appointment);

        return $deadline !== null && $deadline->isFuture();
    }

    /**
     * @throws AppointmentCannotBeCancelledException
     */
    public function cancel(PatientIdentity $patient, string $appointmentId): Appointment
    {
        $appointment = $this->find($patient, $appointmentId);

        if (! $appointment instanceof Appointment) {
            throw AppointmentCannotBeCancelledException::notFound();
        }

        if (! self::canCancel($appointment)) {
            throw AppointmentCannotBeCancelledException::pastDeadline();
        }

        DB::transaction(function () use ($appointment): void {
            $this->variable->set($appointment->organization_id);
            $this->tenant->runFor($appointment->organization_id, function () use ($appointment): void {
                $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

                if (! in_array($locked->status, [AppointmentStatus::Requested, AppointmentStatus::Confirmed], true)) {
                    throw AppointmentCannotBeCancelledException::pastDeadline();
                }

                $this->cancellations->cancel($locked, 'patient_portal', offerToWaitlist: true);
            });
        });

        $this->audit->record(new AuditEvent(
            action: 'appointment.patient_cancelled',
            resourceType: 'appointments',
            resourceId: (string) $appointment->id,
            patientIdentityId: $patient->id,
            purpose: 'patient_self_service',
            consentGrantId: null,
            result: 'success',
            context: ['channel' => 'patient_portal'],
            actorUserId: $patient->user_id,
            actingOrganizationId: $appointment->organization_id,
        ));
        $this->audit->flush();

        return CrossTenantAccess::forPatient($patient->id, static fn (): Appointment => Appointment::withoutTenantScope()->findOrFail($appointment->id));
    }

    /**
     * iCalendar dogadjaj za kalendar telefona. Bez usluge i bez imena: samo ordinacija, adresa i
     * vrijeme (kalendar telefona se cesto sinhronizuje sa trecim servisima).
     */
    public function ics(Appointment $appointment): string
    {
        $start = $appointment->slot->start;
        $end = $appointment->slot->end;
        $location = $appointment->location;
        $practice = $appointment->organization->public_name ?? ($location->name ?? '');
        $address = $location instanceof Location ? implode(', ', array_filter([$location->street, $location->city])) : '';
        $format = fn (?\DateTimeInterface $d): string => $d === null ? '' : CarbonImmutable::instance($d)->utc()->format('Ymd\THis\Z');
        $escape = fn (string $v): string => str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $v);

        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//NadjiTermin//Portal//BS',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$appointment->id.'@'.(parse_url(url('/'), PHP_URL_HOST) ?: 'nadjitermin.com'),
            'DTSTAMP:'.$format(now()),
            'DTSTART:'.$format($start),
            'DTEND:'.$format($end),
            'SUMMARY:'.$escape(__('ui.portal_ics_summary', ['practice' => $practice])),
            'LOCATION:'.$escape($address),
            ...(($meeting = app(MeetingLinkResolver::class)->urlFor($appointment)) !== null ? ['URL:'.$meeting] : []),
            'BEGIN:VALARM',
            'TRIGGER:-PT2H',
            'ACTION:DISPLAY',
            'DESCRIPTION:'.$escape(__('ui.portal_ics_summary', ['practice' => $practice])),
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]);
    }
}
