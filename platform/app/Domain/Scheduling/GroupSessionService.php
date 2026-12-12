<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Billing\Deposits\DepositRequirement;
use App\Domain\Billing\Deposits\DepositService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Grupni termini (ADR T-0001 korak 4, `services.group_capacity`). Termin-SESIJA je jedan potvrdjen red u `appointments`
 * bez klijenta: osoblje i resursi se rezervisu JEDNOM kroz BookingService::confirm (ista booking transakcija i
 * EXCLUDE constraint kao za individualni termin), a polaznici su redovi u `appointment_attendees`.
 *
 * Popunjenost se provjerava pod `FOR UPDATE` zakljucavanjem reda sesije, pa dva istovremena prijavljivanja ne mogu
 * preci kapacitet. Prvi polaznik pravi sesiju; ako dva zahtjeva istovremeno prprave istu sesiju, drugi pada na
 * EXCLUDE (savepoint unutar transakcije) i prijavljuje se na vec kreiranu sesiju. Sesija bez aktivnih polaznika se
 * otkazuje i oslobadja osoblje i resurse. Depozit je po polazniku (`appointment_deposits.attendee_id`): mjesto se drzi kao
 * `pending_deposit` (racuna se u popunjenost) do uplate ili isteka roka, a sesija ostaje potvrdjena.
 */
final class GroupSessionService
{
    public function __construct(private readonly BookingService $bookings, private readonly DepositService $deposits) {}

    public function join(
        Service $service,
        Location $location,
        ProviderEngagement $engagement,
        CarbonImmutable $start,
        CarbonImmutable $end,
        string $patientIdentityId,
        string $source = 'public_web',
        ?PatientIdentity $depositPayer = null,
        ?DepositRequirement $deposit = null,
    ): Appointment {
        $capacity = (int) $service->group_capacity;

        if ($capacity < 2) {
            throw new InvalidArgumentException('Usluga nije grupna (group_capacity).');
        }

        return DB::transaction(function () use ($service, $location, $engagement, $start, $end, $patientIdentityId, $source, $capacity, $depositPayer, $deposit): Appointment {
            $session = $this->lockSession($service, $location, $engagement->provider_id, $start);

            if (! $session instanceof Appointment) {
                try {
                    $created = $this->bookings->confirm($service, $location, $engagement, $start, $end, null, $source);
                    $session = Appointment::query()->whereKey($created->id)->lockForUpdate()->firstOrFail();
                } catch (SlotNoLongerAvailableException $e) {
                    // Istovremeni zahtjev je napravio sesiju prije nas (EXCLUDE): prijavljujemo se na nju.
                    $session = $this->lockSession($service, $location, $engagement->provider_id, $start) ?? throw $e;
                }
            }

            $already = AppointmentAttendee::query()
                ->where('appointment_id', $session->id)
                ->where('patient_identity_id', $patientIdentityId)
                ->where('status', '<>', AppointmentAttendee::CANCELLED)
                ->exists();

            if ($already) {
                return $session;
            }

            if ($this->taken($session) >= $capacity) {
                throw new GroupSessionFullException;
            }

            $withDeposit = $deposit instanceof DepositRequirement && $depositPayer instanceof PatientIdentity;

            $attendee = AppointmentAttendee::create([
                'organization_id' => $session->organization_id,
                'appointment_id' => $session->id,
                'patient_identity_id' => $patientIdentityId,
                'status' => $withDeposit ? AppointmentAttendee::PENDING_DEPOSIT : AppointmentAttendee::BOOKED,
            ]);

            if ($withDeposit) {
                $this->deposits->holdAttendee($attendee, $depositPayer, $deposit);
            }

            return $session;
        });
    }

    /**
     * Odjava polaznika; sesija bez aktivnih polaznika se otkazuje (oslobadja osoblje i resurse).
     */
    public function leave(Appointment $session, string $patientIdentityId, string $reason = 'patient_request'): bool
    {
        return DB::transaction(function () use ($session, $patientIdentityId, $reason): bool {
            $locked = Appointment::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            $attendee = AppointmentAttendee::query()
                ->where('appointment_id', $locked->id)
                ->where('patient_identity_id', $patientIdentityId)
                ->whereIn('status', [AppointmentAttendee::BOOKED, AppointmentAttendee::PENDING_DEPOSIT])
                ->first();

            if (! $attendee instanceof AppointmentAttendee) {
                return false;
            }

            // Depozit se razrjesava po pravilu lokacije (vraca se ili ostaje biznisu) prije oslobadjanja mjesta.
            $this->deposits->onAttendeeCancelled($attendee->id, $reason);

            return $this->dropAttendee($attendee->id, 'group_empty');
        });
    }

    /**
     * Mjesto polaznika se oslobadja (odustajanje ili istek depozita); sesija bez aktivnih polaznika se otkazuje.
     */
    public function dropAttendee(string $attendeeId, string $emptyReason = 'group_empty'): bool
    {
        return DB::transaction(function () use ($attendeeId): bool {
            $attendee = AppointmentAttendee::query()->whereKey($attendeeId)->first();

            if (! $attendee instanceof AppointmentAttendee) {
                return false;
            }

            $locked = Appointment::query()->whereKey($attendee->appointment_id)->lockForUpdate()->firstOrFail();

            $changed = AppointmentAttendee::query()
                ->whereKey($attendeeId)
                ->whereIn('status', [AppointmentAttendee::BOOKED, AppointmentAttendee::PENDING_DEPOSIT])
                ->update(['status' => AppointmentAttendee::CANCELLED]) > 0;

            if ($changed && $this->taken($locked) === 0 && $locked->status !== AppointmentStatus::Cancelled) {
                app(CancellationService::class)->cancel($locked, 'group_empty', false);
            } elseif ($changed && $locked->status !== AppointmentStatus::Cancelled) {
                // Oslobodjeno mjesto na sesiji koja ostaje: ponuda prvom polazniku sa liste cekanja (prihvatanje ide kroz join()).
                $this->offerFreedSpot($locked);
            }

            return $changed;
        });
    }

    private function offerFreedSpot(Appointment $session): void
    {
        if (! WaitlistOfferService::isOfferable($session)) {
            return;
        }

        app(WaitlistOfferService::class)->offerFreedSlot($session);
    }

    /**
     * Polaznik nije dosao: status `no_show` i depozit (ako je placen) ostaje biznisu.
     */
    public function markNoShow(string $attendeeId): bool
    {
        return DB::transaction(function () use ($attendeeId): bool {
            $changed = AppointmentAttendee::query()
                ->whereKey($attendeeId)
                ->where('status', AppointmentAttendee::BOOKED)
                ->update(['status' => AppointmentAttendee::NO_SHOW]) > 0;

            if ($changed) {
                $this->deposits->onAttendeeNoShow($attendeeId);
            }

            return $changed;
        });
    }

    public function taken(Appointment $session): int
    {
        return AppointmentAttendee::query()
            ->where('appointment_id', $session->id)
            ->where('status', '<>', AppointmentAttendee::CANCELLED)
            ->count();
    }

    /**
     * Postojece sesije grupne usluge sa slobodnim mjestima u prozoru (za ponudu uz slobodne slotove).
     *
     * @return list<array{starts_at: string, ends_at: string, provider_id: string, location_id: string, service_id: string, spots_left: int}>
     */
    public function openSessions(Service $service, Location $location, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $capacity = (int) $service->group_capacity;

        if ($capacity < 2) {
            return [];
        }

        /** @var list<array{starts_at: string, ends_at: string, provider_id: string, location_id: string, service_id: string, spots_left: int}> $open */
        $open = RunsInTenant::run($location->organization_id, function () use ($service, $location, $from, $to, $capacity): array {
            $rows = [];

            $sessions = Appointment::query()
                ->where('service_id', $service->id)
                ->where('location_id', $location->id)
                ->where('status', AppointmentStatus::Confirmed->value)
                ->whereRaw('lower(slot) >= ? AND lower(slot) < ?', [$from->utc()->toIso8601String(), $to->utc()->toIso8601String()])
                ->get();

            foreach ($sessions as $session) {
                $left = $capacity - $this->taken($session);

                if ($left > 0 && $session->provider_id !== null && $session->slot->start !== null && $session->slot->end !== null) {
                    $rows[] = [
                        'starts_at' => $session->slot->start->toIso8601String(),
                        'ends_at' => $session->slot->end->toIso8601String(),
                        'provider_id' => $session->provider_id,
                        'location_id' => $location->id,
                        'service_id' => $service->id,
                        'spots_left' => $left,
                    ];
                }
            }

            return $rows;
        });

        return $open;
    }

    private function lockSession(Service $service, Location $location, string $providerId, CarbonImmutable $start): ?Appointment
    {
        return Appointment::query()
            ->where('service_id', $service->id)
            ->where('location_id', $location->id)
            ->where('provider_id', $providerId)
            ->where('status', AppointmentStatus::Confirmed->value)
            ->whereRaw('lower(slot) = ?', [$start->utc()->toIso8601String()])
            ->lockForUpdate()
            ->first();
    }
}
