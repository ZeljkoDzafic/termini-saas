<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Billing\Plans\PlanLimitExceededException;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\Location;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ponavljajuci termini koje kreira osoblje (po uzoru na AppointmentSeriesService iz mojpsihoterapeut). Serija je recept; svaki termin je OBICAN termin
 * rezervisan kroz isti BookingService (ponovna provjera osoblja i resursa u transakciji + EXCLUDE), pa podsjetnici, racuni i otkazivanje rade po terminu.
 *
 * - Ucestalost: sedmicno ili svake druge sedmice; kraj: broj termina (najvise 52) ILI zadnji datum (bar jedno je obavezno).
 * - Izuzeti datumi (praznik, godisnji) se preskacu i NE broje se u broj termina.
 * - Termin koji se ne moze rezervisati (zauzet, osoblje nedostupno, zatvaranje, limit plana) se preskace, ili se cijela serija prekida (`abort`).
 * - Klijent dobija JEDNU poruku (za prvi termin); ostali se prave bez poruke (`quiet`).
 * - Vrijeme se drzi po lokalnom satu lokacije kroz promjenu ljetnog/zimskog vremena.
 * Zove se u tenant kontekstu (RLS).
 */
final class AppointmentSeriesService
{
    public const int MAX_OCCURRENCES = 52;

    /** Gornja granica sirenja datuma da `until` daleko u buducnosti ne radi beskonacnu petlju. */
    private const int MAX_SPAN_DAYS = 800;

    public const string CONFLICT_TAKEN = 'taken';

    public const string CONFLICT_PLAN_LIMIT = 'plan_limit';

    public const string CONFLICT_LICENSE = 'license';

    public function __construct(private readonly BookingService $booking, private readonly CancellationService $cancellations, private readonly AuditLogger $audit) {}

    /**
     * Datumi koje serija proizvodi (UTC pocetci).
     *
     * @param  list<string>  $excluded  Y-m-d datumi (lokalni) bez termina
     * @return list<CarbonImmutable>
     */
    public function dates(CarbonImmutable $first, string $timezone, string $frequency, ?int $count, ?CarbonImmutable $until, array $excluded = []): array
    {
        if (! in_array($frequency, [AppointmentSeries::WEEKLY, AppointmentSeries::BIWEEKLY], true)) {
            throw new InvalidArgumentException('Nepoznata ucestalost.');
        }

        if (($count === null || $count < 1) && ! $until instanceof CarbonImmutable) {
            throw new InvalidArgumentException('Serija trazi broj termina ili zadnji datum.');
        }

        $step = $frequency === AppointmentSeries::BIWEEKLY ? 2 : 1;
        $limit = min($count ?? self::MAX_OCCURRENCES, self::MAX_OCCURRENCES);
        $skip = array_flip($excluded);
        $local = $first->setTimezone($timezone);
        $out = [];

        for ($k = 0; $k * $step * 7 <= self::MAX_SPAN_DAYS && count($out) < $limit; $k++) {
            $at = $local->addWeeks($k * $step);

            if ($until instanceof CarbonImmutable && $at->toDateString() > $until->toDateString()) {
                break;
            }

            if (isset($skip[$at->toDateString()])) {
                continue;
            }

            $out[] = $at->utc();
        }

        return $out;
    }

    /**
     * @param  'skip'|'abort'  $onConflict  preskoci termine koji se ne mogu rezervisati, ili ne kreiraj nista kad bilo koji ne moze
     * @param  list<string>  $excluded
     * @return array{series: AppointmentSeries|null, created: list<Appointment>, skipped: list<array{at: CarbonImmutable, reason: string}>}
     */
    public function create(
        Service $service,
        Location $location,
        ProviderEngagement $engagement,
        string $patientIdentityId,
        CarbonImmutable $first,
        string $frequency,
        ?int $count = null,
        ?CarbonImmutable $until = null,
        array $excluded = [],
        string $onConflict = 'skip',
        ?string $userId = null,
    ): array {
        $excluded = array_values(array_unique(array_filter($excluded, static fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1)));
        $dates = $this->dates($first, $location->timezone, $frequency, $count, $until, $excluded);

        if ($dates === []) {
            throw new InvalidArgumentException('Serija nema datuma.');
        }

        $created = [];
        $skipped = [];
        $series = null;

        try {
            DB::transaction(function () use ($service, $location, $engagement, $patientIdentityId, $first, $frequency, $count, $until, $excluded, $onConflict, $userId, $dates, &$created, &$skipped, &$series): void {
                // Jedna serija po lokaciji odjednom: provjere i upisi se ne smiju preplitati.
                DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['series:'.$location->id]);

                $series = AppointmentSeries::create([
                    'organization_id' => $location->organization_id,
                    'location_id' => $location->id,
                    'service_id' => $service->id,
                    'provider_id' => $engagement->provider_id,
                    'patient_identity_id' => $patientIdentityId,
                    'frequency' => $frequency,
                    'starts_at' => $first,
                    'occurrences' => $count !== null ? min(max($count, 1), self::MAX_OCCURRENCES) : null,
                    'until_date' => $until?->toDateString(),
                    'excluded_dates' => $excluded,
                    'created_by_user_id' => $userId,
                ]);

                foreach ($dates as $at) {
                    $reason = null;

                    try {
                        // Savepoint po terminu: konflikt jednog ne smije prekinuti cijelu transakciju.
                        $created[] = DB::transaction(fn (): Appointment => $this->booking->confirm(
                            $service,
                            $location,
                            $engagement,
                            $at,
                            $at->addMinutes($service->duration_min),
                            $patientIdentityId,
                            'staff',
                            $series->id,
                            quiet: $created !== [],
                        ));
                    } catch (SlotNoLongerAvailableException) {
                        $reason = self::CONFLICT_TAKEN;
                    } catch (PlanLimitExceededException) {
                        $reason = self::CONFLICT_PLAN_LIMIT;
                    } catch (InvalidLicenseForBookingException) {
                        $reason = self::CONFLICT_LICENSE;
                    }

                    if ($reason !== null) {
                        $skipped[] = ['at' => $at, 'reason' => $reason];
                    }
                }

                if ($created === [] || ($onConflict === 'abort' && $skipped !== [])) {
                    throw new SeriesAbortedException;
                }
            });
        } catch (SeriesAbortedException) {
            // Nista se ne cuva (cijela transakcija je vracena, zajedno sa porukama koje idu poslije commita).
            $created = [];
            $series = null;
        }

        if ($series instanceof AppointmentSeries) {
            $this->audit($series, 'appointment_series.created', ['created' => count($created), 'skipped' => count($skipped)], $userId);
        }

        return ['series' => $series, 'created' => $created, 'skipped' => $skipped];
    }

    /**
     * Otkazuje buduce termine serije od `$from` (zadano: sada). Zavrseni i no-show termini se ne diraju; lista cekanja dobija svaki oslobodjeni termin.
     */
    public function cancelFrom(AppointmentSeries $series, ?CarbonImmutable $from = null, string $reason = 'patient_request', ?string $userId = null): int
    {
        $from ??= CarbonImmutable::now();
        $count = 0;

        $occurrences = Appointment::query()
            ->where('series_id', $series->id)
            ->whereRaw('lower(slot) >= ?', [$from->utc()->toIso8601String()])
            ->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::Held->value, AppointmentStatus::Requested->value])
            ->orderByRaw('lower(slot)')
            ->get();

        foreach ($occurrences as $appointment) {
            $this->cancellations->cancel($appointment, $reason);
            $count++;
        }

        $live = Appointment::query()->where('series_id', $series->id)->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::Held->value, AppointmentStatus::Requested->value, AppointmentStatus::CheckedIn->value, AppointmentStatus::InProgress->value])->exists();

        if (! $live) {
            $series->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
        }

        $this->audit($series, 'appointment_series.cancelled_from', ['cancelled' => $count], $userId);

        return $count;
    }

    /** Otkazuje JEDAN termin (izuzetak); ostatak serije ostaje. */
    public function cancelOccurrence(Appointment $appointment, string $reason = 'patient_request'): void
    {
        $this->cancellations->cancel($appointment, $reason);
        $appointment->forceFill(['series_exception' => true])->save();
    }

    /**
     * @param  array<string, int|string>  $context
     */
    private function audit(AppointmentSeries $series, string $action, array $context, ?string $userId): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'appointment_series',
            resourceId: $series->id,
            patientIdentityId: null,
            purpose: 'scheduling',
            consentGrantId: null,
            result: 'success',
            context: $context,
            actorUserId: $userId,
            actingOrganizationId: $series->organization_id,
        ));
    }
}
