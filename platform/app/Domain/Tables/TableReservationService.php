<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Domain\Billing\Deposits\DepositRequirement;
use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Crm\ClientBookingGuard;
use App\Domain\Identity\CurrentUserContext;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\NoShowService;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentConfirmed;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\TableReservation;
use App\Models\TableSetting;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Rezervacija stola (spec 006). Rezervacija je red u `appointments` (bez pruzaoca i usluge) + `table_reservations`; sto je red u
 * `appointment_resources`, pa zivotni ciklus (potvrda, dolazak, no-show, otkaz, depozit, podsjetnici) ide postojecim servisima.
 *
 * Bez dvostruke dodjele (Ustav §5), u dva sloja:
 *  1. unutar transakcije se uzima `pg_advisory_xact_lock` po (lokacija, lokalni dan) i dodjela se RACUNA OPET (nikad se ne vjeruje slotu
 *     iz ponude); kapacitet smjene i overbooking se brojaju pod istim zakljucavanjem;
 *  2. `EXCLUDE USING gist` na `appointment_resources` je zadnja garancija (SQLSTATE 23P01) za bilo koji put koji ne uzme zakljucavanje;
 *     pokusaj se ponavlja najvise {@see self::ATTEMPTS} puta sa novom dodjelom, pa pada u TableNotAvailableException.
 * Sve metode se zovu u tenant kontekstu (RLS). Audit sadrzi samo identifikatore i brojeve, nikad napomenu ni kontakt.
 */
final class TableReservationService
{
    private const int ATTEMPTS = 3;

    /** Statusi iz kojih se rezervacija jos smije mijenjati (vrijeme, broj gostiju, sto). */
    private const array EDITABLE = [AppointmentStatus::Requested, AppointmentStatus::Held, AppointmentStatus::Confirmed];

    public function __construct(
        private readonly TableAvailability $availability,
        private readonly PatientRegistrar $registrar,
        private readonly ClientBookingGuard $guard,
        private readonly DepositService $deposits,
        private readonly AppointmentLifecycleService $lifecycle,
        private readonly CancellationService $cancellations,
        private readonly NoShowService $noShows,
        private readonly AuditLogger $audit,
        private readonly CurrentUserContext $currentUser,
        private readonly GuestMatcher $matcher,
    ) {}

    /**
     * @param  'online'|'staff'  $channel
     *
     * @throws TableNotAvailableException
     * @throws TableRuleException
     */
    public function book(
        Location $location,
        CarbonImmutable $start,
        int $party,
        GuestContact $guest,
        string $channel = 'online',
        ?string $notes = null,
        ?string $occasion = null,
        ?string $areaId = null,
        ?PatientIdentity $patient = null,
    ): TableBooking {
        $settings = TableConfig::settings($location);

        if (! $location->table_booking_enabled) {
            throw new TableRuleException(TableRuleException::DISABLED);
        }

        if ($channel === 'online' && ($party < 1 || $party > $settings->max_party_size)) {
            throw new TableRuleException(TableRuleException::PARTY_TOO_LARGE);
        }

        $occasion = $occasion !== null && in_array($occasion, TableConfig::OCCASIONS, true) ? $occasion : null;
        $notes = $notes !== null ? mb_substr(trim($notes), 0, 500) : null;

        return DB::transaction(function () use ($location, $start, $party, $guest, $channel, $notes, $occasion, $areaId, $patient, $settings): TableBooking {
            $this->lock($location, $start);

            if ($patient instanceof PatientIdentity && $channel === 'online') {
                $this->guard->assertMayBookOnline($patient->id);
            }

            $identity = $patient ?? $this->identity($location, $guest, $settings, $channel === 'online');
            $this->relate($location, $identity, $channel === 'online' ? 'table_booking' : 'staff_booking');

            for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
                $slot = $this->availability->slotAt($location, $start, $party, $areaId, public: $channel === 'online');

                if (! $slot instanceof TableSlot) {
                    throw new TableNotAvailableException;
                }

                try {
                    return DB::transaction(fn (): TableBooking => $this->persist($location, $slot, $party, $guest, $channel, $notes, $occasion, $identity, $settings->auto_confirm, $this->requirement($location, $party, $channel)));
                } catch (QueryException $e) {
                    if (! $this->isExclusionViolation($e)) {
                        throw $e;
                    }
                }
            }

            throw new TableNotAvailableException;
        });
    }

    /**
     * Gost bez rezervacije: sjeda odmah (status u toku), po potrebi na izabrani sto/stolove.
     *
     * @param  list<string>|null  $tableIds
     *
     * @throws TableNotAvailableException
     * @throws TableRuleException
     */
    public function walkIn(Location $location, int $party, ?GuestContact $guest = null, ?array $tableIds = null, ?string $areaId = null): TableBooking
    {
        if (! $location->table_booking_enabled) {
            throw new TableRuleException(TableRuleException::DISABLED);
        }

        $now = CarbonImmutable::now()->startOfMinute();

        $booking = DB::transaction(function () use ($location, $party, $guest, $tableIds, $areaId, $now): TableBooking {
            $this->lock($location, $now);
            $identity = $guest instanceof GuestContact ? $this->identity($location, $guest, TableConfig::settings($location), false) : null;

            if ($identity instanceof PatientIdentity) {
                $this->relate($location, $identity, 'staff_booking');
            }

            $slot = $this->availability->slotAt($location, $now, $party, $areaId, public: false, anyTime: true);

            if ($tableIds !== null) {
                $slot = $this->manualSlot($location, $now, $party, $tableIds);
            }

            if (! $slot instanceof TableSlot) {
                throw new TableNotAvailableException;
            }

            try {
                return DB::transaction(fn (): TableBooking => $this->persist($location, $slot, $party, $guest ?? new GuestContact('', ''), 'walk_in', null, null, $identity, true, null));
            } catch (QueryException $e) {
                throw $this->isExclusionViolation($e) ? new TableNotAvailableException(previous: $e) : $e;
            }
        });

        $this->seat($booking->appointment);

        return $booking;
    }

    /**
     * Pomjera vrijeme i/ili broj gostiju: sto se dodjeljuje ponovo (vlastiti stol se racuna kao slobodan).
     *
     * @throws TableNotAvailableException
     * @throws TableRuleException
     */
    public function reschedule(Appointment $appointment, CarbonImmutable $newStart, ?int $newParty = null, bool $public = true): Appointment
    {
        $location = $this->locationOf($appointment);

        return DB::transaction(function () use ($appointment, $newStart, $newParty, $public, $location): Appointment {
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $reservation = $this->reservationOf($locked);

            if (! in_array($locked->status, self::EDITABLE, true)) {
                throw new TableRuleException(TableRuleException::INVALID_STATE);
            }

            $party = $newParty ?? $reservation->party_size;
            $settings = TableConfig::settings($location);

            if ($public && ($party < 1 || $party > $settings->max_party_size)) {
                throw new TableRuleException(TableRuleException::PARTY_TOO_LARGE);
            }

            $this->lock($location, $newStart);
            $oldStart = $locked->slot->start;
            $slot = $this->availability->slotAt($location, $newStart, $party, null, $public, $locked->id);

            if (! $slot instanceof TableSlot) {
                throw new TableNotAvailableException;
            }

            try {
                DB::transaction(function () use ($locked, $reservation, $slot, $party): void {
                    AppointmentResource::query()->where('appointment_id', $locked->id)->where('active', true)->update(['active' => false]);
                    $this->assign($locked, $slot);
                    $locked->slot = new TimeRange($slot->start, $slot->end);
                    $locked->reschedule_count++;
                    $locked->save();
                    $reservation->forceFill(['party_size' => $party, 'shift_id' => $slot->shiftId, 'overbooked' => $slot->overbooked])->save();
                });
            } catch (QueryException $e) {
                throw $this->isExclusionViolation($e) ? new TableNotAvailableException(previous: $e) : $e;
            }

            $this->record($locked, 'table_reservation.rescheduled', ['from' => $oldStart?->toIso8601String(), 'to' => $slot->start->toIso8601String(), 'party_size' => $party]);

            if ($locked->status === AppointmentStatus::Confirmed) {
                event(new AppointmentConfirmed((string) $locked->id, $locked->organization_id));
            }

            return $locked;
        });
    }

    /**
     * Osoblje premjesta rezervaciju na drugi sto ili kombinaciju stolova (isti boravak). Kapacitet mora biti dovoljan, a stolovi slobodni.
     *
     * @param  list<string>  $tableIds
     *
     * @throws TableRuleException
     */
    public function moveToTables(Appointment $appointment, array $tableIds): Appointment
    {
        $location = $this->locationOf($appointment);

        return DB::transaction(function () use ($appointment, $tableIds, $location): Appointment {
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $reservation = $this->reservationOf($locked);

            if (! in_array($locked->status, [...self::EDITABLE, AppointmentStatus::CheckedIn, AppointmentStatus::InProgress], true)) {
                throw new TableRuleException(TableRuleException::INVALID_STATE);
            }

            $start = $locked->slot->start ?? throw new TableRuleException(TableRuleException::INVALID_STATE);
            $end = $locked->slot->end ?? throw new TableRuleException(TableRuleException::INVALID_STATE);
            $this->lock($location, $start);
            $tables = DiningTable::query()->where('location_id', $location->id)->where('active', true)->whereIn('id', $tableIds)->get();

            if ($tables->count() !== count(array_unique($tableIds)) || $tables->isEmpty()) {
                throw new TableRuleException(TableRuleException::TABLE_TOO_SMALL);
            }

            if ($tables->sum('capacity_max') < $reservation->party_size) {
                throw new TableRuleException(TableRuleException::TABLE_TOO_SMALL);
            }

            $window = new TimeRange($start, $end->addMinutes(TableConfig::settings($location)->buffer_min));
            $from = array_map(static fn (AppointmentResource $r): string => $r->resource_id, AppointmentResource::query()->where('appointment_id', $locked->id)->where('active', true)->get()->all());

            try {
                DB::transaction(function () use ($locked, $reservation, $tables, $window): void {
                    AppointmentResource::query()->where('appointment_id', $locked->id)->where('active', true)->update(['active' => false]);

                    foreach ($tables->sortBy('id') as $table) {
                        AppointmentResource::create(['appointment_id' => $locked->id, 'resource_id' => $table->resource_id, 'slot' => $window, 'active' => true]);
                    }

                    $reservation->forceFill(['overbooked' => false])->save();
                });
            } catch (QueryException $e) {
                throw $this->isExclusionViolation($e) ? new TableRuleException(TableRuleException::TABLE_BUSY) : $e;
            }

            $this->record($locked, 'table_reservation.moved', ['from_resources' => count($from), 'to_tables' => $tables->count()]);

            return $locked;
        });
    }

    /** Dolazak gosta (prijavljen, jos nije sjeo). */
    public function arrive(Appointment $appointment): Appointment
    {
        $this->lifecycle->checkIn($appointment);
        $this->reservationOf($appointment)->forceFill(['arrived_at' => CarbonImmutable::now()])->save();

        return $appointment;
    }

    /** Gost je sjeo (status u toku); ako nije prethodno prijavljen, dolazak se biljezi istovremeno. */
    public function seat(Appointment $appointment): Appointment
    {
        $this->lifecycle->start($appointment);
        $reservation = $this->reservationOf($appointment);
        $reservation->forceFill(['arrived_at' => $reservation->arrived_at ?? CarbonImmutable::now(), 'seated_at' => CarbonImmutable::now()])->save();

        return $appointment;
    }

    /** Zavrseno: sto se oslobadja odmah, prije isteka planiranog boravka. */
    public function complete(Appointment $appointment): Appointment
    {
        $this->lifecycle->complete($appointment);

        DB::transaction(function () use ($appointment): void {
            AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->update(['active' => false]);
            $this->reservationOf($appointment)->forceFill(['finished_at' => CarbonImmutable::now()])->save();
        });

        return $appointment;
    }

    /** Gost nije dosao: sto se oslobadja, depozit se zadrzava po pravilu lokacije (DepositService, listener na AppointmentNoShow). */
    public function noShow(Appointment $appointment): Appointment
    {
        $this->noShows->markNoShow($appointment);
        $this->record($appointment, 'table_reservation.no_show', []);

        return $appointment;
    }

    /** Otkaz (osoblje ili gost); `patient_request` primjenjuje pravilo depozita za kasno otkazivanje. */
    public function cancel(Appointment $appointment, string $reason = 'staff_request'): Appointment
    {
        $this->cancellations->cancel($appointment, $reason, offerToWaitlist: false);
        $this->record($appointment, 'table_reservation.cancelled', ['reason' => $reason]);

        return $appointment;
    }

    /** Potvrda zahtjeva (auto_confirm isključen). */
    public function confirm(Appointment $appointment): Appointment
    {
        DB::transaction(function () use ($appointment): void {
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AppointmentStatus::Requested) {
                throw new TableRuleException(TableRuleException::INVALID_STATE);
            }

            $locked->status = AppointmentStatus::Confirmed;
            $locked->save();
            $appointment->status = AppointmentStatus::Confirmed;
        });

        $this->record($appointment, 'table_reservation.confirmed', []);
        event(new AppointmentConfirmed((string) $appointment->id, $appointment->organization_id));

        return $appointment;
    }

    public function reservationOf(Appointment $appointment): TableReservation
    {
        return TableReservation::query()->whereKey($appointment->id)->firstOrFail();
    }

    /**
     * @param  list<string>  $tableIds
     */
    private function manualSlot(Location $location, CarbonImmutable $start, int $party, array $tableIds): ?TableSlot
    {
        $tables = DiningTable::query()->where('location_id', $location->id)->where('active', true)->whereIn('id', $tableIds)->get();
        $settings = TableConfig::settings($location);

        if ($tables->isEmpty() || $tables->count() !== count(array_unique($tableIds)) || $tables->sum('capacity_max') < $party) {
            return null;
        }

        $end = $start->addMinutes(TableConfig::dwellMinutes($location, $settings, $party));

        return new TableSlot($start, $end, $end->addMinutes($settings->buffer_min), null, array_values(array_map(Row::str(...), $tables->sortBy('id')->pluck('id')->all())));
    }

    private function persist(
        Location $location,
        TableSlot $slot,
        int $party,
        GuestContact $guest,
        string $channel,
        ?string $notes,
        ?string $occasion,
        ?PatientIdentity $identity,
        bool $autoConfirm,
        ?DepositRequirement $requirement,
    ): TableBooking {
        $status = match (true) {
            $requirement instanceof DepositRequirement => AppointmentStatus::Held,
            $channel === 'online' && ! $autoConfirm => AppointmentStatus::Requested,
            default => AppointmentStatus::Confirmed,
        };

        $appointment = Appointment::create([
            'organization_id' => $location->organization_id,
            'location_id' => $location->id,
            'patient_identity_id' => $identity?->id,
            'provider_id' => null,
            'service_id' => null,
            'slot' => new TimeRange($slot->start, $slot->end),
            'status' => $status,
            'source' => 'table_'.$channel,
        ]);

        $this->assign($appointment, $slot);

        $reservation = TableReservation::create([
            'appointment_id' => $appointment->id,
            'organization_id' => $location->organization_id,
            'location_id' => $location->id,
            'shift_id' => $slot->shiftId,
            'party_size' => $party,
            'channel' => $channel,
            'occasion' => $occasion,
            'notes_enc' => EncryptedBinary::encrypt($notes !== null && $notes !== '' ? $notes : null),
            'guest_email_enc' => EncryptedBinary::encrypt($guest->email !== null && $guest->email !== '' ? mb_strtolower(trim($guest->email)) : null),
            'language' => in_array($guest->language, ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'], true) ? $guest->language : 'sr',
            'overbooked' => $slot->overbooked,
        ]);

        $deposit = null;

        if ($status === AppointmentStatus::Held) {
            $deposit = $this->deposits->holdExisting($appointment, $identity ?? throw new TableRuleException(TableRuleException::INVALID_STATE), $requirement);
        }

        $this->record($appointment, 'table_reservation.created', [
            'channel' => $channel,
            'party_size' => $party,
            'tables' => count($slot->tableIds),
            'overbooked' => $slot->overbooked,
            'status' => $status->value,
            'deposit' => $deposit !== null,
        ]);

        if ($status === AppointmentStatus::Confirmed && $channel !== 'walk_in') {
            event(new AppointmentConfirmed((string) $appointment->id, $appointment->organization_id));
        }

        return new TableBooking($appointment, $reservation, $slot, $deposit);
    }

    private function assign(Appointment $appointment, TableSlot $slot): void
    {
        if ($slot->tableIds === []) {
            return;
        }

        $resources = DiningTable::query()->whereIn('id', $slot->tableIds)->orderBy('id')->pluck('resource_id', 'id');

        foreach ($slot->tableIds as $tableId) {
            AppointmentResource::create([
                'appointment_id' => $appointment->id,
                'resource_id' => $resources[$tableId],
                'slot' => new TimeRange($slot->start, $slot->windowEnd),
                'active' => true,
            ]);
        }
    }

    private function requirement(Location $location, int $party, string $channel): ?DepositRequirement
    {
        $settings = TableConfig::settings($location);

        if ($channel !== 'online' || ! $settings->deposit_enabled || $settings->deposit_per_person === null || $party < $settings->deposit_min_party) {
            return null;
        }

        /** @var numeric-string $perPerson */
        $perPerson = Row::str($settings->deposit_per_person);
        $amount = bcmul($perPerson, (string) $party, 2);

        return $this->deposits->requirementForAmount($location, $amount);
    }

    /**
     * Gost bez naloga: novi identitet, osim kad je ukljuceno spajanje gostiju i gost je pristao (online) odnosno unosi osoblje; tada se koristi isti
     * identitet kao pri ranijoj posjeti (historija nedolazaka, blokada online zakazivanja).
     */
    private function identity(Location $location, GuestContact $guest, TableSetting $settings, bool $online): PatientIdentity
    {
        $permitted = $this->matcher->permitted($settings, $guest, ! $online);
        $identity = $permitted ? $this->matcher->find($location, $guest) : null;

        if ($identity instanceof PatientIdentity && $online) {
            $this->guard->assertMayBookOnline($identity->id);
        }

        $identity ??= $this->registrar->registerGlobalIdentity([
            'legal_name' => $guest->name !== '' ? $guest->name : null,
            'contact' => $guest->phone !== '' ? $guest->phone : null,
        ]);

        if ($permitted) {
            $this->matcher->remember($location, $identity, $guest, ! $online);
        }

        return $identity;
    }

    private function relate(Location $location, PatientIdentity $identity, string $method): void
    {
        $relationship = PracticeRelationship::query()->firstOrCreate(
            ['organization_id' => $location->organization_id, 'patient_identity_id' => $identity->id],
            ['status' => 'active', 'verification_method' => $method, 'verified_at' => $method === 'table_booking' ? null : now()],
        );

        if ($relationship->status !== 'active') {
            $relationship->forceFill(['status' => 'active'])->save();
        }

        $this->registrar->registerAtOrganization($identity, $location->organization_id);
    }

    private function locationOf(Appointment $appointment): Location
    {
        return Location::query()->whereKey($appointment->location_id)->firstOrFail();
    }

    /**
     * Serijalizuje upis po (lokacija, lokalni dan) do kraja transakcije: kapacitet smjene i overbooking nisu pokriveni EXCLUDE-om.
     */
    private function lock(Location $location, CarbonImmutable $at): void
    {
        $key = $location->id.'|'.$at->setTimezone($location->timezone)->toDateString();
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(Appointment $appointment, string $action, array $context): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'appointments',
            resourceId: (string) $appointment->id,
            patientIdentityId: $appointment->patient_identity_id,
            purpose: 'scheduling',
            consentGrantId: null,
            result: 'success',
            context: $context,
            actorUserId: $this->currentUser->id(),
            actingOrganizationId: $appointment->organization_id,
        ));
    }

    private function isExclusionViolation(QueryException $e): bool
    {
        if (in_array($e->getCode(), ['23P01', '40P01'], true)) {
            return true;
        }

        $info = $e->errorInfo ?? null;

        return is_array($info) && in_array($info[0] ?? null, ['23P01', '40P01'], true);
    }
}
