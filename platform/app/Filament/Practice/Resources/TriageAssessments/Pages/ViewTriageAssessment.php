<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TriageAssessments\Pages;

use App\Filament\Practice\Resources\TriageAssessments\Tables\TriageAssessmentsTable;
use App\Filament\Practice\Resources\TriageAssessments\TriageAssessmentResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * Read-only prikaz (ViewRecord::mount() autorizuje preko TriageAssessmentPolicy::view(), isti
 * obrazac kao Pages\ViewClinicalNote). "Pregledaj" header akcija je ISTA instanca kao u
 * Tables\TriageAssessmentsTable (dijeljena preko public static metode) — nema duplirane logike.
 */
class ViewTriageAssessment extends ViewRecord
{
    protected static string $resource = TriageAssessmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TriageAssessmentsTable::reviewAction(),
        ];
    }
}
