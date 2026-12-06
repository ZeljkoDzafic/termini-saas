<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\Location;
use App\Models\PublicHoliday;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * T1007: praznici su administrativni podatak (`public_holidays`), nikad hardkodovana lista u
 * kodu. Izdvojeno iz OpeningHoursResolver-a (koji je ovu logiku ranije imao privatno) u
 * samostalan resolver da je OpenNowChecker/ClosureService mogu koristiti bez duplirane logike i
 * bez zavisnosti od cijelog OpeningHoursResolver-a.
 *
 * `PublicHoliday` je globalna referentna tabela (bez organization_id) — nema tenant scope, pa se
 * ovdje ne postavlja pitanje TenantContext-a, sto je bitno jer se koristi i iz javnog
 * (neautentikovanog) "otvoreno sada" toka (ZADATAK 5).
 */
final class PublicHolidayResolver
{
    /**
     * Puni dani koji padaju na državni praznik za jurisdikciju lokacije, kao pozitivan IntervalSet
     * (pozivalac ga oduzima od radnog vremena).
     *
     * T1007: `$subdivisionCode` (ISO 3166-2, npr. BA-BIH/BA-SRP/BA-BRC — vidi komentar uz tabelu
     * u db/schema.sql sekcija 08) dodaje entitetske praznike te jurisdikcije UZ drzavne
     * (`subdivision_code IS NULL`). Default `null` zadrzava dosadasnje ponasanje (samo drzavni
     * nivo) jer `locations` i dalje NEMA kolonu za entitet BiH, samo `country_code` — pozivalac
     * koji zna jurisdikciju lokacije (buduca kolona/konfiguracija ordinacije) je prosljedjuje
     * eksplicitno. Namjerno dokumentovano ogranicenje, ne propust.
     */
    public function intervalSet(Location $location, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, ?string $subdivisionCode = null): IntervalSet
    {
        if ($location->country_code === null) {
            return IntervalSet::empty();
        }

        $timezone = $location->timezone;
        $fromDate = $rangeStart->setTimezone($timezone)->toDateString();
        $untilDate = $rangeEnd->setTimezone($timezone)->toDateString();

        $holidays = $this->jurisdictionQuery($location->country_code, $subdivisionCode)
            ->whereBetween('holiday_date', [$fromDate, $untilDate])
            ->get();

        $ranges = [];

        foreach ($holidays as $holiday) {
            $day = $holiday->holiday_date;
            // Carbon::createFromFormat() vraca ?static (null na neuspjeh), NE `false` kao native
            // DateTime::createFromFormat() — provjera je ispravljena da zaista hvata neuspjeh
            // parsiranja umjesto da poziva ->addDay() na eventualnom null rezultatu.
            $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $day->toDateString().' 00:00:00', $timezone);
            $end = $start?->addDay();

            if ($start !== null && $end !== null) {
                $ranges[] = new TimeRange($start, $end);
            }
        }

        return IntervalSet::of(...$ranges);
    }

    /**
     * Da li dati trenutak (u timezone-u lokacije) pada na drzavni praznik — koristan kratki upit
     * za OpenNowChecker bez potrebe da gradi cijeli IntervalSet za jedan trenutak.
     *
     * T1007: `$subdivisionCode` ukljucuje i entitetske praznike te jurisdikcije — ista semantika
     * i isto ogranicenje kao kod intervalSet() (vidi komentar tamo).
     */
    public function isHoliday(Location $location, CarbonImmutable $instant, ?string $subdivisionCode = null): bool
    {
        if ($location->country_code === null) {
            return false;
        }

        $localDate = $instant->setTimezone($location->timezone)->toDateString();

        return $this->jurisdictionQuery($location->country_code, $subdivisionCode)
            ->where('holiday_date', $localDate)
            ->exists();
    }

    /**
     * Zajednicki upit za jurisdikciju: drzavni praznici (`subdivision_code IS NULL`) uvijek,
     * plus entitetski praznici date subdivizije kad je pozivalac zna. Praznik drugog entiteta
     * se NIKAD ne vraca (T1007 acceptance) — `orWhere` je striktno na proslijedjeni kod.
     *
     * @return Builder<PublicHoliday>
     */
    private function jurisdictionQuery(string $countryCode, ?string $subdivisionCode): Builder
    {
        return PublicHoliday::query()
            ->where('country_code', $countryCode)
            ->where(/** @param Builder<PublicHoliday> $query */ static function (Builder $query) use ($subdivisionCode): void {
                $query->whereNull('subdivision_code');

                if ($subdivisionCode !== null) {
                    $query->orWhere('subdivision_code', $subdivisionCode);
                }
            });
    }
}
