<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Availability\Slot;
use App\Domain\Directory\Contracts\OpenNowResolver;
use App\Domain\Scheduling\BookingLimitGuard;
use App\Domain\Scheduling\GroupSessionService;
use App\Enums\BookingMode;
use App\Models\Location;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Javno otkrivanje dostupnosti (T503, `spec.md` US-09) BEZ curenja privatnih detalja: odgovor
 * ove klase nikad ne sadrzi ime pacijenta, razlog posjete (`appointments.triage_summary`), niti
 * pojedinacne rezervacije — samo agregiranu slobodu/zauzetost (broj zauzetih intervala danas,
 * "otvoreno sada", "prima nove pacijente"). `provider_busy_intervals` se koristi ISKLJUCIVO za
 * COUNT — nijedno polje pojedinacnog reda (appointment_id, slot granice pacijenta) se ne vraca.
 *
 * NAPOMENA ZA SPAJANJE: kad app/Domain/Availability/AvailabilityEngine (drugi agent, paralelno)
 * bude gotov, on postaje kanonski izvor za stvarno slobodne termine (uz radno vrijeme, buffere,
 * resurse); ovaj servis ostaje kao tanak javni "sazetak dostupnosti" sloj iznad njega, ne
 * zamjena za pun booking search.
 */
final readonly class SlotDiscoveryService
{
    public function __construct(
        private OpenNowResolver $openNowResolver,
        private AvailabilityEngine $availabilityEngine,
        private TenantContext $tenantContext,
        private BookingLimitGuard $limits,
        private SetsPostgresTenantVariable $tenantVariable,
    ) {}

    /**
     * T503 (spec.md US-09): javna lista SLOBODNIH slotova za jednu javno izlistanu lokaciju i
     * jednu javnu uslugu. Ne racuna nista sama — delegira postojecem AvailabilityEngine-u (koraci
     * 1-6 booking algoritma iz plan.md), a zatim projektuje rezultat na ISKLJUCIVO javna polja.
     *
     * Zasto TenantContext::runFor(): AvailabilityEngine i njegovi resolveri namjerno koriste
     * tenant-scoped upite (BelongsToTenant), pa im treba kontekst. Ovdje se kontekst postavlja
     * na organizaciju KOJOJ LOKACIJA PRIPADA — semanticki identicno obrascu
     * `withoutTenantScope()->where('organization_id', ...)` iz publicAvailabilitySummary()
     * (anoniman javni upit, eksplicitno ogranicen na jednu organizaciju), samo izrazeno kroz
     * kontekst jer se potpisi Availability domena ne smiju mijenjati. Nikad se ne koristi
     * organizacija pozivaoca (pozivalac je anoniman) niti bilo koja druga.
     *
     * Garancije o curenju (acceptance T503): AvailabilityEngine::findSlots() vraca samo Slot DTO
     * (provider/location/service/start/end) — bez appointment_id, bez patient_identity_id, bez
     * ijednog polja iz organization_patient_records — a hitna rezerva ostaje skrivena jer se
     * poziva sa includeEmergencyReserved=false (korak 8: javni kanal nikad ne vidi rezervisane
     * hitne slotove).
     *
     * @return list<array{starts_at: string, ends_at: string, provider_id: string, location_id: string, service_id: string}>
     */
    public function publicFreeSlots(
        Location $location,
        Service $service,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): array {
        /** @var list<Slot> $slots */
        // Transakcija sa RLS parametrom: motor cita tabele pod RLS-om (engagement_schedules, resources, provider_absences...),
        // a javni pozivalac je anoniman (bez tenant varijable u bazi).
        $slots = DB::transaction(function () use ($location, $service, $from, $to): array {
            $this->tenantVariable->set($location->organization_id);

            return $this->tenantContext->runFor(
                $location->organization_id,
                fn (): array => $this->availabilityEngine->findSlots(
                    $service,
                    $location,
                    $from,
                    $to,
                    includeEmergencyReserved: false,
                ),
            );
        });

        $public = [];
        [$earliest, $latest] = self::bookingWindow($location, null, $service);
        $slots = $this->withoutFullDays($location, $service, $slots);

        foreach ($slots as $slot) {
            // Pravila online rezervacije lokacije (minimalna najava, najvise dana unaprijed): vaze
            // za svaki javni kanal jer svi idu kroz ovu metodu. Filtrira se rezultat, ne prozor,
            // da mreza slotova ostane poravnata (10:00, 10:30, ...).
            if ($slot->start->lessThan($earliest) || $slot->start->greaterThan($latest)) {
                continue;
            }

            // Odbrambeno: findSlots() sa includeEmergencyReserved=false vec ne vraca rezervisane
            // hitne slotove, ali se javna projekcija NIKAD ne oslanja samo na to (Ustav §1/§8 —
            // hitna rezerva je nevidljiva javnom kanalu i kad se interna implementacija promijeni).
            if ($slot->emergencyReserved) {
                continue;
            }

            $public[] = [
                'starts_at' => $slot->start->toIso8601String(),
                'ends_at' => $slot->end->toIso8601String(),
                'provider_id' => $slot->providerId,
                'location_id' => $slot->locationId,
                'service_id' => $slot->serviceId,
            ];
        }

        // Grupna usluga (T-0001 korak 4): uz slobodne slotove nude se i postojece sesije sa slobodnim mjestima.
        if (($service->group_capacity ?? 0) >= 2 && $service->booking_mode === BookingMode::Direct) {
            $known = [];
            foreach ($public as $item) {
                $known[$item['provider_id'].'|'.$item['starts_at']] = true;
            }

            foreach (app(GroupSessionService::class)->openSessions($service, $location, $from, $to) as $session) {
                $start = CarbonImmutable::parse($session['starts_at']);

                if ($start->lessThan($earliest) || $start->greaterThan($latest) || isset($known[$session['provider_id'].'|'.$session['starts_at']])) {
                    continue;
                }

                $public[] = ['starts_at' => $session['starts_at'], 'ends_at' => $session['ends_at'], 'provider_id' => $session['provider_id'], 'location_id' => $session['location_id'], 'service_id' => $session['service_id']];
            }

            usort($public, static fn (array $a, array $b): int => CarbonImmutable::parse($a['starts_at'])->getTimestamp() <=> CarbonImmutable::parse($b['starts_at'])->getTimestamp());
        }

        return $public;
    }

    /**
     * Prozor u kojem je online rezervacija dozvoljena za lokaciju: od "sada + minimalna najava" do
     * kraja dana koji je `booking_max_advance_days` dana od danas (lokalno vrijeme lokacije).
     * Usluga moze prepisati najavu i horizont (`services.min_notice_minutes`/`max_advance_days`).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function bookingWindow(Location $location, ?CarbonImmutable $now = null, ?Service $service = null): array
    {
        $now ??= CarbonImmutable::now();
        $minNotice = $service !== null ? ($service->min_notice_minutes ?? $location->booking_min_notice_minutes) : $location->booking_min_notice_minutes;
        $maxAdvance = $service !== null ? ($service->max_advance_days ?? $location->booking_max_advance_days) : $location->booking_max_advance_days;

        return [
            $now->addMinutes(max(0, $minNotice)),
            $now->setTimezone($location->timezone)->addDays(max(1, $maxAdvance))->endOfDay(),
        ];
    }

    /**
     * Izbacuje slotove dana koji je dostigao limit rezervacija (lokacija/usluga/pruzalac).
     * Bez ijednog postavljenog limita ne radi nijedan upit. Brojanje ide u transakciji sa RLS
     * parametrom jer je `appointments` zasticena, a pozivalac je anoniman.
     *
     * @param  list<Slot>  $slots
     * @return list<Slot>
     */
    private function withoutFullDays(Location $location, Service $service, array $slots): array
    {
        if ($slots === []) {
            return $slots;
        }

        $engagements = ProviderEngagement::withoutTenantScope()
            ->where('organization_id', $location->organization_id)
            ->where('location_id', $location->id)
            ->where('booking_enabled', true)
            ->get()
            ->keyBy('provider_id')
            ->all();

        $any = $location->max_bookings_per_day !== null || $service->max_bookings_per_day !== null;

        foreach ($engagements as $engagement) {
            $any = $any || $engagement->max_bookings_per_day !== null;
        }

        if (! $any) {
            return $slots;
        }

        return DB::transaction(function () use ($location, $service, $slots, $engagements): array {
            $this->tenantVariable->set($location->organization_id);

            return $this->tenantContext->runFor($location->organization_id, function () use ($location, $service, $slots, $engagements): array {
                $memo = [];

                return array_values(array_filter(
                    $slots,
                    fn (Slot $slot): bool => ! $this->limits->isFull($location, $service, $slot->providerId, $slot->start, $engagements, $memo),
                ));
            });
        });
    }

    /**
     * @return array{open_now: bool, accepting_new_patients: bool, busy_intervals_today: int}
     */
    public function publicAvailabilitySummary(Location $location, ?CarbonImmutable $atUtc = null): array
    {
        $localNow = ($atUtc ?? CarbonImmutable::now(new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($location->timezone));

        $providerIds = ProviderEngagement::withoutTenantScope()
            ->where('location_id', $location->id)
            ->pluck('provider_id');

        $busyCount = 0;

        if ($providerIds->isNotEmpty()) {
            $busyCount = ProviderBusyInterval::query()
                ->whereIn('provider_id', $providerIds)
                ->where('active', true)
                ->whereRaw('slot && tstzrange(?, ?)', [
                    $localNow->startOfDay()->toIso8601String(),
                    $localNow->endOfDay()->toIso8601String(),
                ])
                ->count();
        }

        return [
            'open_now' => $this->openNowResolver->isOpenNow($location, $atUtc),
            'accepting_new_patients' => ProviderEngagement::withoutTenantScope()
                ->where('location_id', $location->id)
                ->where('accepting_new_patients', true)
                ->where('booking_enabled', true)
                ->exists(),
            'busy_intervals_today' => $busyCount,
        ];
    }
}
