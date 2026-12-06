<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Enums\AbsenceVisibility;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Jedinstven servis koji odlucuje sta jedna organizacija smije vidjeti od odsustva stomatologa
 * upisanog u drugoj organizaciji (ili u istoj). AVAILABILITY-CLOSURES.md "Cross-practice busy
 * mask" / spec.md US-02 acceptance / FR-022. T1006 napomena: implementirano kao jedan servis da
 * se ne duplira logika izmedju AbsenceService (T1005, vidljivost unutar iste ordinacije) i
 * cross-practice slucaja (T1006, vidljivost izmedju dvije ordinacije) — obje su ista odluka
 * primijenjena sa razlicitim "posmatracem".
 *
 * ProviderAbsence koristi BelongsToTenant, sto znaci da upit pod trenutnim TenantContext-om
 * NIKAD ne bi vratio odsustvo upisano u drugoj organizaciji (global scope bi ga sakrio prije nego
 * sto ova klasa uopste dobije priliku da primijeni cross-practice pravilo). Zato ovdje namjerno
 * koristimo ProviderAbsence::withoutTenantScope() — ovo NIJE opsti bypass (BelongsToTenant
 * docblock ga rezervise za Platform panel), nego uzak, dokumentovan izuzetak: citamo SVE redove
 * provajdera preko organizacija, ali ISKLJUCIVO da bismo odmah primijenili visibilityFor() i
 * vratili pozivaocu samo IntervalSet (bez ikakvog drugog polja) za redove koji prodju proveru —
 * ekvivalentno "shared-by-grant" konceptu iz ARCHITECTURE.md, gdje policy/aplikacioni sloj
 * nadoknadjuje ono sto RLS namjerno ne pokriva za ovu tabelu.
 */
final class CrossPracticeBusyMask
{
    /**
     * @return IntervalSet Zauzece providera vidljivo iz ugla $viewingOrganizationId — nikad ne
     *                     nosi razlog, naziv ordinacije porijekla ili pacijenta, jer IntervalSet
     *                     strukturno ne moze nositi nista osim pocetka/kraja intervala.
     */
    public function busyIntervalSet(
        Provider $provider,
        ?string $viewingOrganizationId,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
    ): IntervalSet {
        $absences = $this->overlappingAbsences($provider, $rangeStart, $rangeEnd);

        $ranges = [];

        foreach ($absences as $absence) {
            if ($this->visibilityFor($absence, $viewingOrganizationId) === MaskVisibility::Hidden) {
                continue;
            }

            $ranges[] = $absence->slot;
        }

        return IntervalSet::of(...$ranges);
    }

    /**
     * Redovi odsustva sa punim detaljima, ali samo oni koje $viewingOrganizationId smije vidjeti
     * u obliku 'details' (T1005: unutar iste ordinacije, i samo kad je visibility='details').
     * Nikad ne vraca cross-practice redove sa detaljima — cross-practice je uvijek MaskOnly.
     *
     * @return Collection<int, ProviderAbsence>
     */
    public function detailedAbsencesVisibleTo(
        Provider $provider,
        string $viewingOrganizationId,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
    ): Collection {
        return $this->overlappingAbsences($provider, $rangeStart, $rangeEnd)
            ->filter(fn (ProviderAbsence $absence): bool => $this->visibilityFor($absence, $viewingOrganizationId) === MaskVisibility::Details)
            ->values();
    }

    public function visibilityFor(ProviderAbsence $absence, ?string $viewingOrganizationId): MaskVisibility
    {
        if ($absence->organization_id === null) {
            // Licno odsustvo bez organizacije porijekla (schema.sql sekcija 03: organization_id
            // je nullable) — nema "druge ordinacije" od koje bi se sakrio razlog, pa vazi njegov
            // sopstveni visibility bez cross-practice ogranicenja.
            return $absence->visibility === AbsenceVisibility::Details
                ? MaskVisibility::Details
                : MaskVisibility::MaskOnly;
        }

        if ($viewingOrganizationId !== null && $absence->organization_id === $viewingOrganizationId) {
            return $absence->visibility === AbsenceVisibility::Details
                ? MaskVisibility::Details
                : MaskVisibility::MaskOnly;
        }

        // Druga organizacija: AVAILABILITY-CLOSURES.md "Cross-practice busy mask" — vidljivo
        // SAMO uz saglasnost (cross_practice_shared), i tada iskljucivo kao neproziran interval,
        // nikad sa razlogom, bez obzira na absence->visibility polje.
        return $absence->cross_practice_shared ? MaskVisibility::MaskOnly : MaskVisibility::Hidden;
    }

    /**
     * @return Collection<int, ProviderAbsence>
     */
    private function overlappingAbsences(Provider $provider, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): Collection
    {
        $window = new TimeRange($rangeStart, $rangeEnd);

        return ProviderAbsence::withoutTenantScope()
            ->where('provider_id', $provider->id)
            ->get()
            ->filter(fn (ProviderAbsence $absence): bool => $this->overlaps($absence->slot, $window))
            ->values();
    }

    private function overlaps(TimeRange $a, TimeRange $b): bool
    {
        return IntervalSet::of($a)->intersect(IntervalSet::of($b))->isEmpty() === false;
    }
}
