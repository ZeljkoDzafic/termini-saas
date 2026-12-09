<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\ProviderEngagement;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Limiti rezervacija po danu (lokacija, usluga, pruzalac) za JAVNE kanale. "Dan" je lokalni
 * kalendarski dan lokacije; u broj ulaze svi termini osim otkazanih (zahtjev, rezervacija,
 * potvrda, posjeta i zavrsen termin zauzimaju kapacitet).
 *
 * Dvije upotrebe: (1) SlotDiscoveryService::publicFreeSlots() ne nudi slotove dana koji je pun;
 * (2) PublicBookingService ponovo provjerava pri samoj rezervaciji, pod advisory lock-om
 * (lokacija + dan), da dva istovremena zahtjeva ne probiju limit. Osoblje u panelu zaobilazi limit.
 *
 * Mora se zvati u tenant kontekstu i unutar transakcije sa postavljenim RLS parametrom
 * (`appointments` ima FORCE ROW LEVEL SECURITY).
 */
final class BookingLimitGuard
{
    /**
     * Da li ima ijedno ogranicenje koje vrijedi za ovu kombinaciju (brza provjera da se bez
     * limita ne radi nijedan COUNT upit).
     */
    public function hasLimits(Location $location, Service $service, ?ProviderEngagement $engagement): bool
    {
        return $location->max_bookings_per_day !== null
            || $service->max_bookings_per_day !== null
            || $engagement?->max_bookings_per_day !== null;
    }

    /**
     * @param  array<array-key, ProviderEngagement|null>  $engagements  providerId => angazman na lokaciji (predracunato)
     * @param  array<string, int>  $memo  keš brojaca za jedan poziv (vidi countFor)
     */
    public function isFull(Location $location, Service $service, string $providerId, CarbonImmutable $start, array $engagements, array &$memo): bool
    {
        $engagement = $engagements[$providerId] ?? null;

        if (! $this->hasLimits($location, $service, $engagement)) {
            return false;
        }

        $day = $start->setTimezone($location->timezone)->toDateString();

        if ($location->max_bookings_per_day !== null
            && $this->countFor($location, $day, null, null, $memo) >= $location->max_bookings_per_day) {
            return true;
        }

        if ($service->max_bookings_per_day !== null
            && $this->countFor($location, $day, $service->id, null, $memo) >= $service->max_bookings_per_day) {
            return true;
        }

        return $engagement?->max_bookings_per_day !== null
            && $this->countFor($location, $day, null, $providerId, $memo) >= $engagement->max_bookings_per_day;
    }

    /**
     * Serverska provjera pri rezervaciji. Uzima advisory lock (lokacija + dan) do kraja
     * transakcije, pa brojanje i upis termina ne mogu preplesti sa drugim zahtjevom.
     *
     * @throws SlotNoLongerAvailableException
     */
    public function assertWithinLimits(Location $location, Service $service, string $providerId, CarbonImmutable $start): void
    {
        $day = $start->setTimezone($location->timezone)->toDateString();
        $engagement = ProviderEngagement::query()
            ->where('provider_id', $providerId)
            ->where('location_id', $location->id)
            ->where('booking_enabled', true)
            ->first();

        if (! $this->hasLimits($location, $service, $engagement)) {
            return;
        }

        DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['booking-limit|'.$location->id.'|'.$day]);

        $memo = [];

        if ($this->isFull($location, $service, $providerId, $start, [$providerId => $engagement], $memo)) {
            throw new SlotNoLongerAvailableException('Dnevni limit rezervacija je popunjen za odabrani dan.');
        }
    }

    /**
     * Koliko je aktivnih termina tog dana: za cijelu lokaciju, za uslugu ili za pruzaoca.
     *
     * @param  array<string, int>  $memo
     */
    private function countFor(Location $location, string $day, ?string $serviceId, ?string $providerId, array &$memo): int
    {
        $key = $day.'|'.($serviceId ?? '-').'|'.($providerId ?? '-');

        if (isset($memo[$key])) {
            return $memo[$key];
        }

        $from = CarbonImmutable::parse($day, $location->timezone)->startOfDay();
        $to = $from->addDay();

        return $memo[$key] = Appointment::query()
            ->where('location_id', $location->id)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when($serviceId !== null, fn (Builder $q): Builder => $q->where('service_id', $serviceId))
            ->when($providerId !== null, fn (Builder $q): Builder => $q->where('provider_id', $providerId))
            ->whereRaw('lower(slot) >= ? AND lower(slot) < ?', [$from->utc()->toIso8601String(), $to->utc()->toIso8601String()])
            ->count();
    }
}
