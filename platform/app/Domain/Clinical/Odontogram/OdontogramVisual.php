<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

use App\Enums\Dentition;
use Carbon\CarbonImmutable;

/**
 * Vizuelni model odontograma v2: za svaki zub oblik (sjekutic, ocnjak, pretkutnjak, kutnjak),
 * boje po povrsinama i oznake cijelog zuba (krunica, endodoncija, implantat, nedostaje).
 * Raspored je isti kao OdontogramChartViewModel ("pogled na pacijenta", ogledalno oko
 * sredisnje linije), pa vazi ista klinicka garancija lijeve/desne strane.
 *
 * @phpstan-type SurfaceMark array{color: string, planned: bool, at: \Carbon\CarbonImmutable}
 * @phpstan-type VisualTooth array{code: string, category: string, column: int, row: int, kind: string, surfaces: array<string, SurfaceMark>, crown: ?array{planned: bool}, root_canal: ?array{planned: bool}, implant: ?array{planned: bool}, missing: bool, extraction_planned: bool, labels: list<string>, has_findings: bool}
 */
final class OdontogramVisual
{
    /**
     * @return list<VisualTooth>
     */
    public static function build(OdontogramSnapshot $snapshot, Dentition $dentition): array
    {
        $byTooth = [];

        foreach ($snapshot->entries() as $entry) {
            $byTooth[$entry->tooth->value()][] = $entry;
        }

        $grid = [];

        foreach (OdontogramChartViewModel::build($snapshot, $dentition) as $cell) {
            $grid[] = [$cell->fdiCode, $cell->column, $cell->row, $cell->category->value];
        }

        $teeth = [];

        foreach ($grid as [$code, $column, $row, $category]) {
            $tooth = FdiToothCode::fromString($code);
            $visual = [
                'code' => $code,
                'category' => $category,
                'column' => $column,
                'row' => $row,
                'kind' => self::kind($tooth),
                'surfaces' => [],
                'crown' => null,
                'root_canal' => null,
                'implant' => null,
                'missing' => false,
                'extraction_planned' => false,
                'labels' => [],
                'has_findings' => false,
            ];

            foreach ($byTooth[$code] ?? [] as $entry) {
                $finding = $entry->clinicalCode !== null ? OdontogramFinding::tryFrom($entry->clinicalCode) : null;
                $planned = $entry->status === ToothEventStatus::Planned || $entry->status === ToothEventStatus::InProgress;
                $visual['has_findings'] = true;

                if (! $finding instanceof OdontogramFinding) {
                    $visual['labels'][] = ($entry->clinicalCode ?? $entry->eventType->value).($planned ? ' (plan)' : '');

                    continue;
                }

                $visual['labels'][] = $finding->label().($entry->surface !== null ? ' '.$entry->surface->value : '').($planned ? ' · '.self::plannedLabel() : '');

                match ($finding) {
                    OdontogramFinding::Crown => $visual['crown'] = ['planned' => $planned],
                    OdontogramFinding::RootCanal => $visual['root_canal'] = ['planned' => $planned],
                    OdontogramFinding::Implant => $visual['implant'] = ['planned' => $planned],
                    OdontogramFinding::Missing => $visual['missing'] = true,
                    OdontogramFinding::Extraction => $planned ? $visual['extraction_planned'] = true : $visual['missing'] = true,
                    default => null,
                };

                if ($finding->isSurfaceLevel()) {
                    $surfaces = $entry->surface !== null ? [$entry->surface->value] : ['O'];

                    foreach ($surfaces as $surface) {
                        // Na istoj povrsini: postojeci/uradjen nalaz ima prednost nad planiranim, a
                        // izmedju njih pobjedjuje NOVIJI (plomba poslije karijesa prikazuje plombu).
                        $current = $visual['surfaces'][$surface] ?? null;
                        $newer = $current === null || $entry->effectiveAt->greaterThanOrEqualTo($current['at']);

                        if ($current === null || ($current['planned'] && ! $planned) || ($current['planned'] === $planned && $newer)) {
                            $visual['surfaces'][$surface] = ['color' => $finding->color(), 'planned' => $planned, 'at' => $entry->effectiveAt];
                        }
                    }
                }
            }

            $teeth[] = $visual;
        }

        return $teeth;
    }

    /**
     * Sinteticki primjer za javne stranice (naslovna, /za-ordinacije): bez baze i bez ijednog
     * stvarnog pacijenta.
     *
     * @return list<VisualTooth>
     */
    public static function demo(): array
    {
        $at = CarbonImmutable::parse('2026-03-12 10:00');
        $make = fn (string $tooth, OdontogramFinding $finding, ToothEventStatus $status, ?string $surface = null, int $days = 0): ToothStateEntry => new ToothStateEntry(
            tooth: FdiToothCode::fromString($tooth),
            surface: $surface !== null ? ToothSurface::from($surface) : null,
            eventType: $finding->eventType(),
            status: $status,
            clinicalCode: $finding->value,
            effectiveAt: $at->addDays($days),
            organizationId: 'demo',
            sourceToothEventId: 'demo-'.$tooth.$finding->value.($surface ?? ''),
        );

        return self::build(new OdontogramSnapshot([
            $make('16', OdontogramFinding::Filling, ToothEventStatus::Completed, 'O'),
            $make('16', OdontogramFinding::Filling, ToothEventStatus::Completed, 'M'),
            $make('26', OdontogramFinding::RootCanal, ToothEventStatus::Completed, null, 3),
            $make('26', OdontogramFinding::Crown, ToothEventStatus::Completed, null, 20),
            $make('36', OdontogramFinding::Caries, ToothEventStatus::Observed, 'O'),
            $make('36', OdontogramFinding::Caries, ToothEventStatus::Observed, 'D'),
            $make('46', OdontogramFinding::Implant, ToothEventStatus::Completed, null, 40),
            $make('46', OdontogramFinding::Crown, ToothEventStatus::Completed, null, 90),
            $make('38', OdontogramFinding::Missing, ToothEventStatus::Observed),
            $make('48', OdontogramFinding::Extraction, ToothEventStatus::Planned),
            $make('14', OdontogramFinding::Sealant, ToothEventStatus::Completed, 'O'),
            $make('21', OdontogramFinding::Crown, ToothEventStatus::Planned),
            $make('35', OdontogramFinding::Caries, ToothEventStatus::Observed, 'M'),
        ]), Dentition::Permanent);
    }

    private static function kind(FdiToothCode $tooth): string
    {
        $position = $tooth->position();

        if ($tooth->dentition() === Dentition::Primary) {
            return match (true) {
                $position <= 2 => 'incisor',
                $position === 3 => 'canine',
                default => 'molar',
            };
        }

        return match (true) {
            $position <= 2 => 'incisor',
            $position === 3 => 'canine',
            $position <= 5 => 'premolar',
            default => 'molar',
        };
    }

    private static function plannedLabel(): string
    {
        $value = __('practice.odontogram.planned');

        return is_string($value) ? $value : 'plan';
    }
}
