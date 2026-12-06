<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Vrijednosni objekat koji predstavlja skup vremenskih intervala i implementira algebru nad
 * njima: unija, presjek, oduzimanje i normalizacija. Ovo je srce availability enginea (ADR-0011
 * / ARCHITECTURE.md "Dostupnost kao presjek intervala") — svaki drugi resolver u ovom domenu
 * (radno vrijeme, angažman, resursi) svodi svoj izvor podataka na IntervalSet, a
 * AvailabilityEngine ih kombinuje isključivo kroz ove operacije.
 *
 * Interno, svaki interval se svodi na kanonski poluotvoren oblik [start, end) — isti oblik koji
 * PostgreSQL koristi kao podrazumijevani za tstzrange kad granice nisu eksplicitno navedene
 * (`tstzrange(a, b)` bez trećeg argumenta znači `[)`), i koji stvarno koriste sve migracije u
 * ovom projektu (CHECK lower(period) < upper(period), bez eksplicitnog oblika granica). Ako se
 * doda TimeRange sa drugačijim oblikom granica (npr. isključiv početak), granica se pomjera za
 * jednu mikrosekundu da bi legla na kanonski oblik — ovo je namjerna, dokumentovana odluka, ne
 * slučajna aproksimacija, i nikad se ne primjenjuje na stvarne redove iz baze jer oni već dolaze
 * u [) obliku.
 *
 * Neogranicene granice (start/end === null) se interno mapiraju na vrlo daleku prošlost/
 * budućnost (vidi NEGATIVE_INFINITY/POSITIVE_INFINITY) — ovo je odbrambeni slučaj koji se ne
 * očekuje u stvarnom booking toku (sve zatvaranja, odsustva i termini imaju konkretne granice),
 * ali sprječava da IntervalSet baci grešku ako mu se ipak proslijedi neograničen TimeRange.
 *
 * @phpstan-type CanonicalRange array{start: CarbonImmutable, end: CarbonImmutable}
 */
final readonly class IntervalSet
{
    private const string NEGATIVE_INFINITY = '1000-01-01T00:00:00+00:00';

    private const string POSITIVE_INFINITY = '9999-12-31T00:00:00+00:00';

    /**
     * @param  list<CanonicalRange>  $ranges  Uvijek sortirano po start-u, bez preklapanja, bez
     *                                        dodirivanja (normalizovano) i bez praznih intervala.
     */
    private function __construct(private array $ranges) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * Gradi IntervalSet iz proizvoljne (moguće nesortirane, moguće preklapajuće) liste
     * TimeRange objekata i odmah je normalizuje.
     */
    public static function of(TimeRange ...$ranges): self
    {
        // array_values(): named varijadicni argumenti (npr. IntervalSet::of(a: $x, b: $y)) bi
        // dali string kljuceve, sto krsi list<> garanciju koju fromRanges() ocekuje — malo
        // vjerovatno u praksi (niko ovdje ne imenuje varijadicne argumente), ali ispravno tipski.
        return self::fromRanges(array_values($ranges))->normalize();
    }

    /**
     * Gradi IntervalSet BEZ normalizacije — koristi se u testovima da se normalize() moze
     * eksplicitno pozvati i provjeriti nad namjerno nesredjenim/preklapajucim ulazom.
     *
     * @param  list<TimeRange>  $ranges
     */
    public static function fromRanges(array $ranges): self
    {
        $canonical = [];

        foreach ($ranges as $range) {
            $canonicalRange = self::canonicalize($range);

            if ($canonicalRange !== null) {
                $canonical[] = $canonicalRange;
            }
        }

        return new self($canonical);
    }

    /**
     * @return CanonicalRange|null
     */
    private static function canonicalize(TimeRange $range): ?array
    {
        $start = $range->start === null
            ? CarbonImmutable::parse(self::NEGATIVE_INFINITY)
            : ($range->startInclusive ? $range->start : $range->start->addMicrosecond());

        $end = $range->end === null
            ? CarbonImmutable::parse(self::POSITIVE_INFINITY)
            : ($range->endInclusive ? $range->end->addMicrosecond() : $range->end);

        if (! $start->lessThan($end)) {
            // Prazan ili nevalidan interval (start >= end nakon kanonizacije) — ne ulazi u skup.
            return null;
        }

        return ['start' => $start, 'end' => $end];
    }

    /**
     * @param  CanonicalRange  $canonicalRange
     */
    private static function toTimeRange(array $canonicalRange): TimeRange
    {
        return new TimeRange(
            start: $canonicalRange['start'],
            end: $canonicalRange['end'],
            startInclusive: true,
            endInclusive: false,
        );
    }

    public function isEmpty(): bool
    {
        return $this->ranges === [];
    }

    /**
     * @return list<TimeRange>
     */
    public function ranges(): array
    {
        return array_map(self::toTimeRange(...), $this->ranges);
    }

    /**
     * Sortira i spaja preklapajuće i dodirujuće intervale u minimalan skup neprekinutih
     * intervala. Dva intervala se smatraju "dodirujućim" kad se kraj jednog poklapa sa početkom
     * drugog (kanonski [start, end) oblik: [10,12) i [12,14) dodiruju se i spajaju u [10,14)) —
     * jer u stvarnosti to je jedan neprekinut period dostupnosti/nedostupnosti, ne dva odvojena.
     */
    public function normalize(): self
    {
        if ($this->ranges === []) {
            return $this;
        }

        $sorted = $this->ranges;
        usort($sorted, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        $merged = [];
        $current = $sorted[0];

        for ($i = 1; $i < count($sorted); $i++) {
            $next = $sorted[$i];

            if ($next['start']->lessThanOrEqualTo($current['end'])) {
                if ($next['end']->greaterThan($current['end'])) {
                    $current['end'] = $next['end'];
                }

                continue;
            }

            $merged[] = $current;
            $current = $next;
        }

        $merged[] = $current;

        return new self($merged);
    }

    public function union(self $other): self
    {
        return (new self([...$this->ranges, ...$other->ranges]))->normalize();
    }

    public function intersect(self $other): self
    {
        $result = [];

        foreach ($this->ranges as $a) {
            foreach ($other->ranges as $b) {
                $start = $a['start']->greaterThan($b['start']) ? $a['start'] : $b['start'];
                $end = $a['end']->lessThan($b['end']) ? $a['end'] : $b['end'];

                if ($start->lessThan($end)) {
                    $result[] = ['start' => $start, 'end' => $end];
                }
            }
        }

        return (new self($result))->normalize();
    }

    /**
     * Vraca ovaj skup umanjen za sve intervale iz $other (this MINUS other) — glavna operacija
     * booking algoritma (korak 5 iz plan.md): pozitivni intervali minus unija negativnih.
     */
    public function subtract(self $other): self
    {
        $fragments = $this->ranges;

        foreach ($other->ranges as $cut) {
            $next = [];

            foreach ($fragments as $fragment) {
                if ($cut['end']->lessThanOrEqualTo($fragment['start']) || $cut['start']->greaterThanOrEqualTo($fragment['end'])) {
                    // Nema preklapanja — fragment ostaje netaknut.
                    $next[] = $fragment;

                    continue;
                }

                if ($cut['start']->greaterThan($fragment['start'])) {
                    $next[] = ['start' => $fragment['start'], 'end' => $cut['start']];
                }

                if ($cut['end']->lessThan($fragment['end'])) {
                    $next[] = ['start' => $cut['end'], 'end' => $fragment['end']];
                }
            }

            $fragments = $next;
        }

        return (new self($fragments))->normalize();
    }

    /**
     * Dijeli svaki neprekinuti interval ovog skupa na uzastopne, nepreklapajuce komade tacno
     * $minutes dugacke, pocevsi od pocetka intervala. Zadnji ostatak koji ne moze popuniti
     * cijeli komad od $minutes se odbacuje (ne proizvodi "duh" slot kraci od trazenog trajanja).
     *
     * @return list<TimeRange>
     */
    public function split(int $minutes): array
    {
        if ($minutes <= 0) {
            throw new InvalidArgumentException('Trajanje komada mora biti pozitivno.');
        }

        $slots = [];

        foreach ($this->ranges as $range) {
            $cursor = $range['start'];

            while (true) {
                $slotEnd = $cursor->addMinutes($minutes);

                if ($slotEnd->greaterThan($range['end'])) {
                    break;
                }

                $slots[] = new TimeRange($cursor, $slotEnd, true, false);
                $cursor = $slotEnd;
            }
        }

        return $slots;
    }

    /**
     * Da li skup pokriva dati trenutak — koristi OpenNowChecker i DutyShiftService da provjere
     * "otvoreno sada" bez potrebe da pozivalac sam iterira ->ranges().
     */
    public function containsInstant(CarbonImmutable $instant): bool
    {
        foreach ($this->ranges as $range) {
            if (! $instant->lessThan($range['start']) && $instant->lessThan($range['end'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Da li ovaj skup u potpunosti pokriva $window (ne samo djelimicno) — koristi ga
     * BookingService::confirm() (korak 7 booking algoritma, Ustav §5) da provjeri da li je
     * pruzalac stvarno slobodan tokom CIJELOG trazenog prozora, ne samo u nekom njegovom dijelu.
     * Ispravno je porediti zbirnu duzinu presjeka sa duzinom prozora bas zato sto je $window jedan
     * jedinstven (kontinuiran) interval: da negdje unutra postoji rupa, presjek bi se raspao na
     * fragmente cija je zbirna duzina strogo manja od punog trajanja prozora.
     */
    public function covers(TimeRange $window): bool
    {
        if ($window->start === null || $window->end === null) {
            // Neogranicen prozor se ne moze "u potpunosti pokriti" na smislen nacin u booking
            // kontekstu — odbrambeno false umjesto beskonacne petlje/pogresnog racuna.
            return false;
        }

        $windowMinutes = (int) $window->start->diffInMinutes($window->end);

        return $this->intersect(self::of($window))->totalMinutes() >= $windowMinutes;
    }

    /**
     * Ukupno trajanje skupa u minutama — koristan za testove i za provjeru kapaciteta.
     */
    public function totalMinutes(): int
    {
        $total = 0;

        foreach ($this->ranges as $range) {
            $total += (int) $range['start']->diffInMinutes($range['end']);
        }

        return $total;
    }
}
