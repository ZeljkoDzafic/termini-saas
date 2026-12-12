<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\OnlineMeetings\MeetingLinkResolver;
use App\Domain\Scheduling\PatientResponseService;
use App\Events\AppointmentConfirmed;
use App\Mail\AppointmentConfirmedMail;
use App\Models\Appointment;
use App\Models\PatientIdentity;
use App\Models\TableReservation;
use App\Models\User;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Email potvrda termina pacijentu koji ima nalog sa email adresom (spec 002 PX-13). Transakciona
 * poruka o terminu, ne marketing: bez usluge i bez klinickog sadrzaja (pravilo 7), samo vrijeme,
 * ordinacija, adresa i linkovi za potvrdu/otkaz i portal. Ide u red poslije commita.
 */
final class SendAppointmentConfirmationEmail implements ShouldHandleEventsAfterCommit, ShouldQueue
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function handle(AppointmentConfirmed $event): void
    {
        if ($event->organizationId === null || $event->quiet) {
            return;
        }

        $organizationId = $event->organizationId;

        $mail = DB::transaction(function () use ($event, $organizationId): ?array {
            $this->variable->set($organizationId);

            return $this->tenant->runFor($organizationId, function () use ($event): ?array {
                $appointment = Appointment::query()->with(['location', 'organization'])->find($event->appointmentId);
                $start = $appointment?->slot->start;

                if (! $appointment instanceof Appointment || $start === null || $start->isPast() || $appointment->patient_identity_id === null) {
                    return null;
                }

                // Rezervaciju stola potvrdjuje SendTableReservationConfirmation (drugi tekst i link).
                if (TableReservation::query()->whereKey($appointment->id)->exists()) {
                    return null;
                }

                $user = PatientIdentity::query()->find($appointment->patient_identity_id)?->user_id;
                $recipient = $user !== null ? User::query()->find($user) : null;

                if (! $recipient instanceof User || ! is_string($recipient->email) || $recipient->email === '') {
                    return null;
                }

                $local = CarbonImmutable::instance($start)->setTimezone($appointment->location->timezone ?? 'Europe/Sarajevo');
                $localized = $local->locale($recipient->locale);

                return [$recipient, new AppointmentConfirmedMail(
                    practice: $appointment->organization->public_name ?? ($appointment->location->name ?? ''),
                    address: implode(', ', array_filter([$appointment->location?->street, $appointment->location?->city])),
                    time: $localized instanceof CarbonImmutable ? $localized->translatedFormat('l, d.m.Y. H:i') : $local->format('d.m.Y. H:i'),
                    respondUrl: app(PatientResponseService::class)->link($appointment),
                    locale: $recipient->locale,
                    meetingUrl: app(MeetingLinkResolver::class)->urlFor($appointment),
                )];
            });
        });

        if ($mail === null) {
            return;
        }

        [$recipient, $message] = $mail;
        Mail::to($recipient->email)->locale($recipient->locale)->send($message);
    }
}
