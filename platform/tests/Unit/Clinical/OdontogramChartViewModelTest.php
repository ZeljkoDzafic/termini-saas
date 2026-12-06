<?php

declare(strict_types=1);

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\OdontogramChartViewModel;
use App\Domain\Clinical\Odontogram\OdontogramSnapshot;
use App\Domain\Clinical\Odontogram\ToothChartCategory;
use App\Domain\Clinical\Odontogram\ToothChartEntry;
use App\Domain\Clinical\Odontogram\ToothEventStatus;
use App\Domain\Clinical\Odontogram\ToothEventType;
use App\Domain\Clinical\Odontogram\ToothStateEntry;
use App\Enums\Dentition;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * T205 (prikazni sloj) — cist unit test OdontogramChartViewModel, bez baze/Filament-a (ne treba
 * DatabaseTransactions: OdontogramSnapshot se ovdje rucno konstruise, isto kao data-model.md
 * opisuje vrijednosne objekte). OdontogramSnapshot::planned()/completed()/problems()/existing()
 * klasifikacija je vec dokazana u tests/Feature/Clinical/OdontogramTest.php — ovaj test dokazuje
 * da VIEW-MODEL ispravno preslikava te cetiri liste u cetiri razlicite vizuelne kategorije
 * (spec.md US-04), i da denticija bira ispravan skup/broj zuba (32 stalna, 20 mlijecnih) na
 * ispravnom, ogledalnom rasporedu (ADR-0004 klinicka bezbjednost napomena).
 */
final class OdontogramChartViewModelTest extends TestCase
{
    public function test_maps_snapshot_categories_to_distinct_chart_categories(): void
    {
        $snapshot = new OdontogramSnapshot([
            $this->entry('16', ToothEventType::Material, ToothEventStatus::Observed), // postojece
            $this->entry('17', ToothEventType::Procedure, ToothEventStatus::Planned), // planirano
            $this->entry('18', ToothEventType::Procedure, ToothEventStatus::Completed), // zavrseno
            $this->entry('21', ToothEventType::Condition, ToothEventStatus::Observed), // problem
        ]);

        $byTooth = $this->indexByTooth(OdontogramChartViewModel::build($snapshot, Dentition::Permanent));

        $this->assertSame(ToothChartCategory::Existing, $byTooth['16']->category);
        $this->assertSame(ToothChartCategory::Planned, $byTooth['17']->category);
        $this->assertSame(ToothChartCategory::Completed, $byTooth['18']->category);
        $this->assertSame(ToothChartCategory::Problem, $byTooth['21']->category);

        // Zub bez ijednog dogadjaja i dalje mora biti nacrtan (kompletna FDI mapa), samo bez
        // kategorije — chart ne izostavlja "prazne" zube.
        $this->assertSame(ToothChartCategory::None, $byTooth['11']->category);
    }

    /**
     * Zavrsen "condition" (zub 22) NIJE isto sto i "problem" — isto pravilo koje
     * OdontogramSnapshot::problems() dokazuje na servisnom nivou; ovdje se provjerava da
     * view-model tu razliku prenosi dalje, ne da je nenamjerno spljosti.
     */
    public function test_completed_condition_is_completed_not_problem(): void
    {
        $snapshot = new OdontogramSnapshot([
            $this->entry('22', ToothEventType::Condition, ToothEventStatus::Completed),
        ]);

        $byTooth = $this->indexByTooth(OdontogramChartViewModel::build($snapshot, Dentition::Permanent));

        $this->assertSame(ToothChartCategory::Completed, $byTooth['22']->category);
    }

    public function test_permanent_dentition_produces_32_teeth_across_quadrants_one_to_four(): void
    {
        $entries = OdontogramChartViewModel::build(new OdontogramSnapshot([]), Dentition::Permanent);

        $this->assertCount(32, $entries);
        $this->assertSame($this->expectedCodes([1, 2, 3, 4], 8), $this->sortedCodes($entries));
    }

    public function test_primary_dentition_produces_20_teeth_across_quadrants_five_to_eight(): void
    {
        $entries = OdontogramChartViewModel::build(new OdontogramSnapshot([]), Dentition::Primary);

        $this->assertCount(20, $entries);
        $this->assertSame($this->expectedCodes([5, 6, 7, 8], 5), $this->sortedCodes($entries));
    }

    /**
     * Klinicka bezbjednost (mirroring), ADR-0004 napomena u zadatku: pogresno ogledalo prikazuje
     * pogresnu stranu pacijenta, sto NIJE kozmeticki bug. Zub 18 (gornji desni, najposteriorniji)
     * mora biti u koloni 0 (krajnje LIJEVO na slici — "pogled na pacijenta"), zub 28 (gornji
     * lijevi, najposteriorniji) u posljednjoj koloni ISTOG reda; 11 i 21 (centralni sjekutici)
     * susjedne kolone oko sredisnje linije. Analogno za donju vilicu (48/38).
     */
    public function test_permanent_arches_are_mirrored_left_to_right_around_midline(): void
    {
        $byTooth = $this->indexByTooth(OdontogramChartViewModel::build(new OdontogramSnapshot([]), Dentition::Permanent));

        $this->assertSame(0, $byTooth['18']->row);
        $this->assertSame(0, $byTooth['28']->row);
        $this->assertSame(0, $byTooth['18']->column);
        $this->assertSame(15, $byTooth['28']->column);

        $this->assertSame(7, $byTooth['11']->column);
        $this->assertSame(8, $byTooth['21']->column);

        $this->assertSame(1, $byTooth['48']->row);
        $this->assertSame(1, $byTooth['38']->row);
        $this->assertSame(0, $byTooth['48']->column);
        $this->assertSame(15, $byTooth['38']->column);

        $this->assertSame(7, $byTooth['41']->column);
        $this->assertSame(8, $byTooth['31']->column);
    }

    /**
     * Isto pravilo za mlijecnu denticiju (kvadranti 5-8, pozicije 1-5, max kolona 9).
     */
    public function test_primary_arches_are_mirrored_left_to_right_around_midline(): void
    {
        $byTooth = $this->indexByTooth(OdontogramChartViewModel::build(new OdontogramSnapshot([]), Dentition::Primary));

        $this->assertSame(0, $byTooth['55']->row);
        $this->assertSame(0, $byTooth['55']->column);
        $this->assertSame(9, $byTooth['65']->column);

        $this->assertSame(4, $byTooth['51']->column);
        $this->assertSame(5, $byTooth['61']->column);

        $this->assertSame(1, $byTooth['85']->row);
        $this->assertSame(0, $byTooth['85']->column);
        $this->assertSame(9, $byTooth['75']->column);
    }

    /**
     * FDI kodovi (npr. "16") su numericki stringovi — PHP ih automatski pretvara u int kljuceve
     * niza pri UPISU, ali `$entry->fdiCode` je tipiziran kao generican `string` (ne string-literal),
     * pa PHPStan i dalje vidi konstrukciju niza kao string-keyed. `array-key` (int|string unija)
     * je jedini tip koji tacno opisuje oba kraja (upis i pristup literalom '16') bez nategnutog
     * cast-a na jednu stranu.
     *
     * @param  list<ToothChartEntry>  $entries
     * @return array<array-key, ToothChartEntry>
     */
    private function indexByTooth(array $entries): array
    {
        $byTooth = [];

        foreach ($entries as $entry) {
            $byTooth[$entry->fdiCode] = $entry;
        }

        return $byTooth;
    }

    /**
     * @param  list<ToothChartEntry>  $entries
     * @return list<string>
     */
    private function sortedCodes(array $entries): array
    {
        $codes = array_map(static fn (ToothChartEntry $entry): string => $entry->fdiCode, $entries);
        sort($codes);

        return $codes;
    }

    /**
     * @param  list<int>  $quadrants
     * @return list<string>
     */
    private function expectedCodes(array $quadrants, int $maxPosition): array
    {
        $codes = [];

        foreach ($quadrants as $quadrant) {
            for ($position = 1; $position <= $maxPosition; $position++) {
                $codes[] = sprintf('%d%d', $quadrant, $position);
            }
        }

        sort($codes);

        return $codes;
    }

    private function entry(string $tooth, ToothEventType $eventType, ToothEventStatus $status): ToothStateEntry
    {
        return new ToothStateEntry(
            tooth: FdiToothCode::fromString($tooth),
            surface: null,
            eventType: $eventType,
            status: $status,
            clinicalCode: null,
            effectiveAt: CarbonImmutable::now(),
            organizationId: 'org-1',
            sourceToothEventId: 'event-'.$tooth,
        );
    }
}
