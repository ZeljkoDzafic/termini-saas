<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TriageAssessments\Pages;

use App\Filament\Practice\Resources\TriageAssessments\TriageAssessmentResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Nema "Kreiraj" header akciju — trijažni rezultat nastaje ISKLJUČIVO kroz
 * App\Domain\Clinical\Triage\TriageService::assess(), nikad ručno kroz Filament formu
 * (TriageAssessmentResource je review-only, vidi taj klasin docblock).
 */
class ListTriageAssessments extends ListRecords
{
    protected static string $resource = TriageAssessmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            //
        ];
    }
}
