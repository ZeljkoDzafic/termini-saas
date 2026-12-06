<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

use App\Enums\Dentition;

/**
 * T205 — cisto prezentacioni view-model iznad OdontogramSnapshot (servisni sloj je vec gotov i
 * testiran, tests/Feature/Clinical/OdontogramTest.php), bez ijedne Filament/Livewire zavisnosti
 * (nezavisno testabilan, tests/Unit/Clinical/OdontogramChartViewModelTest.php). ADR-0004: SVG
 * 2D chart, ne 3D model — ovaj objekat proizvodi listu celija koje Blade komponenta
 * (resources/views/components/odontogram/chart.blade.php) samo iterira i crta.
 *
 * Chart UVIJEK crta kompletnu FDI mapu za zadatu denticiju (32 stalna ili 20 mlijecnih zuba),
 * cak i za zub bez ijednog dogadjaja (ToothChartCategory::None) — prazan chart je i dalje
 * validan klinicki prikaz ("nema nalaza"), ne treba ga izostaviti iz grida.
 *
 * Prioritet kategorije kad isti zub ima dogadjaje u vise OdontogramSnapshot kategorija (npr.
 * jedna povrsina planirana, druga vec zavrsena): problem > planirano > zavrseno > postojece.
 * "Problem" (aktivan nalaz) mora ostati vizuelno najuocljiviji jer je klinicki najhitniji —
 * spec.md US-04 trazi da se RAZLIKUJU sve cetiri kategorije, ne da se jedan zub prikaze u sve
 * cetiri boje odjednom.
 */
final class OdontogramChartViewModel
{
    /**
     * @return list<ToothChartEntry>
     */
    public static function build(OdontogramSnapshot $snapshot, Dentition $dentition): array
    {
        $problemTeeth = self::toothSet($snapshot->problems());
        $plannedTeeth = self::toothSet($snapshot->planned());
        $completedTeeth = self::toothSet($snapshot->completed());
        $existingTeeth = self::toothSet($snapshot->existing());

        $entries = [];

        foreach (self::toothCodesFor($dentition) as $code) {
            $category = match (true) {
                isset($problemTeeth[$code]) => ToothChartCategory::Problem,
                isset($plannedTeeth[$code]) => ToothChartCategory::Planned,
                isset($completedTeeth[$code]) => ToothChartCategory::Completed,
                isset($existingTeeth[$code]) => ToothChartCategory::Existing,
                default => ToothChartCategory::None,
            };

            [$column, $row] = self::gridPosition(FdiToothCode::fromString($code));

            $entries[] = new ToothChartEntry(
                fdiCode: $code,
                column: $column,
                row: $row,
                category: $category,
            );
        }

        return $entries;
    }

    /**
     * @param  list<ToothStateEntry>  $entries
     * @return array<string, true>
     */
    private static function toothSet(array $entries): array
    {
        $set = [];

        foreach ($entries as $entry) {
            $set[$entry->tooth->value()] = true;
        }

        return $set;
    }

    /**
     * FDI numeracija za CIJELU denticiju (data-model.md "Odontogram", vidi i FdiToothCode
     * dockblock): stalni zubi kvadranti 1-4 x pozicije 1-8 (32 zuba), mlijecni kvadranti 5-8 x
     * pozicije 1-5 (20 zuba). Namjerno se NE koristi hardkodovana lista kodova — generise se iz
     * istih granica koje FdiToothCode::fromString() validira, da chart nikad ne prikaze zub koji
     * domenski sloj ne bi prihvatio kao validan.
     *
     * @return list<string>
     */
    private static function toothCodesFor(Dentition $dentition): array
    {
        $quadrants = $dentition === Dentition::Permanent ? [1, 2, 3, 4] : [5, 6, 7, 8];
        $maxPosition = $dentition === Dentition::Permanent ? 8 : 5;

        $codes = [];

        foreach ($quadrants as $quadrant) {
            for ($position = 1; $position <= $maxPosition; $position++) {
                $codes[] = sprintf('%d%d', $quadrant, $position);
            }
        }

        return $codes;
    }

    /**
     * Univerzalna FDI konvencija za stomatoloski karton — "pogled na pacijenta" (kao da gledate
     * pacijenta u lice), NE anatomski pogled odozgo: pacijentova DESNA strana je zato na LIJEVOJ
     * strani slike. Gornji red ide gore-desno (Q1/Q5) pa gore-lijevo (Q2/Q6) lijevo->desno na
     * slici; donji red isto dolje-desno (Q4/Q8) pa dolje-lijevo (Q3/Q7) — obje vilice ogledalno
     * oko sredisnje linije, sa najposteriornijim zubom (najveca pozicija) uvijek na VANJSKOM rubu
     * grida i centralnim sjekuticem (pozicija 1) uvijek uz sredisnju liniju.
     *
     * Ovo NIJE kozmeticka odluka: pogresno ogledalo bi prikazalo lijevu stranu pacijenta kao
     * desnu (i obrnuto), sto je klinicki sigurnosni rizik (task napomena), ne samo vizuelni bug.
     * Provjereno u OdontogramChartViewModelTest::test_permanent_upper_arch_is_mirrored_left_to_right_around_midline()
     * — 18 (gornji desni, najposteriorniji) mora izaci u koloni 0, 28 (gornji lijevi,
     * najposteriorniji) u posljednjoj koloni ISTOG reda, 11 i 21 (centralni sjekutici) susjedne
     * kolone oko sredisnje linije.
     *
     * @return array{0: int, 1: int} [kolona, red]
     */
    private static function gridPosition(FdiToothCode $tooth): array
    {
        $quadrant = $tooth->quadrant();
        $position = $tooth->position();
        $maxPosition = $tooth->dentition() === Dentition::Permanent ? 8 : 5;

        $isUpperArch = in_array($quadrant, [1, 2, 5, 6], true);
        $isOuterRightHalf = in_array($quadrant, [1, 4, 5, 8], true);

        $column = $isOuterRightHalf
            ? $maxPosition - $position
            : $maxPosition + ($position - 1);

        $row = $isUpperArch ? 0 : 1;

        return [$column, $row];
    }
}
