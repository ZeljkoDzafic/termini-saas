<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Availability\ClosureService;
use App\Domain\Availability\IntervalSet;
use App\Domain\Availability\OpeningHoursResolver;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\WaitlistEntry;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * T1203 / AVAILABILITY-CLOSURES.md "Interakcija sa waitlist i recall funkcijama".
 *
 * Recall NAMJERNO nije nova tabela: u semi ne postoji nijedna recall kolona/tabela (provjereno u
 * db/schema.sql i migracijama), a migracije su van dosega ovog taska. Recall je zato modelovan kao
 * CISTA domenska funkcija — ulaz je zeljeni datum kontrole + lokacija, izlaz efektivan datum
 * (pomjeren ako pada u objavljeno zatvaranje koje blokira booking). Buduci recall persistence
 * sloj (tabela ili job) samo poziva effectiveRecallDate() prije generisanja podsjetnika.
 *
 * "Prvi radni dan" se NE izvodi iz hardkodovanog pon-pet: dan je radni ako lokacija za taj dan
 * sedmice ima location_opening_hours red (kroz postojeci OpeningHoursResolver, koji vec postuje
 * effective_range sezonskih varijanti, timezone lokacije i oduzima drzavne praznike).
 */
final class RecallReminderService
{
    /**
     * Gornja granica pretrage prvog radnog dana — godina dana je dovoljna za svako realno
     * zatvaranje; iznad toga je konfiguracija lokacije ocito nekonzistentna pa bacamo izuzetak
     * umjesto da vrtimo beskonacnu petlju.
     */
    private const int MAX_SEARCH_DAYS = 366;

    /**
     * Pretraga ide u komadima od mjesec dana da tipican slucaj (zatvaranje od par dana/sedmica)
     * rijesi u jednom prolazu kroz OpeningHoursResolver/ClosureService, bez upita po svakom danu.
     */
    private const int SEARCH_CHUNK_DAYS = 31;

    public function __construct(
        private readonly ClosureService $closures = new ClosureService,
        private readonly OpeningHoursResolver $openingHours = new OpeningHoursResolver,
        private readonly WaitlistService $waitlist = new WaitlistService,
    ) {}

    /**
     * Efektivan datum recall podsjetnika: ako zeljeni datum pada unutar objavljenog zatvaranja
     * koje blokira booking (published=true, blocks_booking=true — draft i cisto informativna
     * zatvaranja NE pomjeraju recall), vraca prvi dan nakon zatvaranja u kojem lokacija ima
     * radno vrijeme; inace vraca zeljeni datum nepromijenjen.
     *
     * Vraceni datum je pocetak dana u timezone-u LOKACIJE (AVAILABILITY-CLOSURES.md: timezone se
     * cuva po lokaciji, nikad po serveru).
     *
     * @throws RecallDateUnresolvableException kad u MAX_SEARCH_DAYS nema nijednog radnog dana
     */
    public function effectiveRecallDate(CarbonImmutable $desiredDate, Location $location): CarbonImmutable
    {
        $day = $desiredDate->setTimezone($location->timezone)->startOfDay();

        if (! $this->isBlockedByClosure($location, $day)) {
            return $day;
        }

        $cursor = $day->addDay();
        $horizon = $day->addDays(self::MAX_SEARCH_DAYS);

        while ($cursor->lessThan($horizon)) {
            $chunkEnd = $cursor->addDays(self::SEARCH_CHUNK_DAYS);

            if ($chunkEnd->greaterThan($horizon)) {
                $chunkEnd = $horizon;
            }

            // Radno vrijeme minus blokirajuca zatvaranja: prvi preostali interval pocinje tacno
            // na prvom radnom danu nakon kraja zatvaranja (dani unutar zatvaranja se ponistavaju
            // oduzimanjem, dani bez location_opening_hours reda ne proizvode pozitivan interval).
            $workable = $this->openingHours->resolve($location, $cursor, $chunkEnd)
                ->subtract($this->closures->blockingIntervalSet($location, $cursor, $chunkEnd));

            $first = $this->firstIntervalStart($workable);

            if ($first !== null) {
                return $first->setTimezone($location->timezone)->startOfDay();
            }

            $cursor = $chunkEnd;
        }

        throw new RecallDateUnresolvableException(sprintf(
            'Nije pronadjen nijedan radni dan za lokaciju %s u %d dana nakon %s — provjeri location_opening_hours.',
            $location->id,
            self::MAX_SEARCH_DAYS,
            $day->toDateString(),
        ));
    }

    /**
     * Pacijenta ciji je termin otkazan zbog zatvaranja (RescheduleWorkflow, ishod CancelWithNotice)
     * stavlja na listu cekanja za istu uslugu na istoj lokaciji, statusom 'waiting' — koristi
     * POSTOJECI WaitlistService::join() tok, pa ce ga CancellationService/offerFirstMatch()
     * automatski uhvatiti kad se oslobodi prvi slot te usluge/lokacije.
     *
     * NAPOMENA (acceptance rupa, svjesna): `waitlist_entries` NEMA provider kolonu (db/schema.sql
     * sekcija 06), pa se "isti stomatolog" ne moze persistovati bez migracije — koja je van dosega
     * ovog taska. Ista usluga + ista lokacija se cuvaju; vezivanje za konkretnog stomatologa trazi
     * novu kolonu (prijedlog: waitlist_entries.provider_id uuid REFERENCES providers(id) +
     * prosirenje WaitlistService::join()/offerFirstMatch()).
     */
    public function joinWaitlistAfterClosureCancellation(Appointment $appointment, int $priority = 0): WaitlistEntry
    {
        if ($appointment->status !== AppointmentStatus::Cancelled) {
            throw new InvalidArgumentException(sprintf(
                'Na waitlist zbog zatvaranja ide samo OTKAZAN termin (appointment %s ima status %s) — otkaz mora proci kroz RescheduleWorkflow, nikad tiho.',
                $appointment->id,
                $appointment->status->value,
            ));
        }

        $patientIdentityId = $appointment->patient_identity_id;

        if ($patientIdentityId === null) {
            throw new InvalidArgumentException(sprintf(
                'Termin %s nema patient_identity_id — anonimni/walk-in termin se ne moze staviti na listu cekanja.',
                $appointment->id,
            ));
        }

        $service = $appointment->service;

        if ($service === null) {
            throw new InvalidArgumentException(sprintf(
                'Termin %s nema uslugu — lista cekanja je po usluzi (waitlist_entries.service_id NOT NULL).',
                $appointment->id,
            ));
        }

        return $this->waitlist->join($patientIdentityId, $service, $appointment->location, priority: $priority);
    }

    /**
     * Da li je dan (u timezone-u lokacije) blokiran objavljenim zatvaranjem: dan sa radnim
     * vremenom je blokiran kad zatvaranje pokrije SVE njegove otvorene intervale (zatvaranje koje
     * pocinje usred dana ostavlja ostatak dana radnim — AVAILABILITY-CLOSURES.md edge case);
     * dan bez radnog vremena je blokiran cim ga zatvaranje dodiruje.
     */
    private function isBlockedByClosure(Location $location, CarbonImmutable $dayStart): bool
    {
        $dayEnd = $dayStart->addDay();
        $blocking = $this->closures->blockingIntervalSet($location, $dayStart, $dayEnd);

        if ($blocking->isEmpty()) {
            return false;
        }

        $open = $this->openingHours->resolve($location, $dayStart, $dayEnd);

        if ($open->isEmpty()) {
            return true;
        }

        return $open->subtract($blocking)->isEmpty();
    }

    private function firstIntervalStart(IntervalSet $set): ?CarbonImmutable
    {
        $ranges = $set->ranges();

        if ($ranges === []) {
            return null;
        }

        // IntervalSet je normalizovan (sortiran po startu) i kanonski intervali uvijek imaju
        // konacne granice, ali TimeRange tip dozvoljava null — odbrambena provjera za PHPStan.
        return $ranges[0]->start;
    }
}
