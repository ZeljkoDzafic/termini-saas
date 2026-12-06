<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

use App\Models\TriageAssessment;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * T603 — human review queue. `reviewed_by`/`reviewed_at` se postavljaju ISKLJUČIVO kroz ovu
 * klasu (nikad direktan `$record->update([...])` iz Filament akcije), isti princip kao
 * App\Domain\Availability\ClosureService ili App\Domain\Clinical\Record\ClinicalNoteService.
 *
 * Ova verzija je namjerno POTVRDA, ne izmjena kategorije/hitnosti — nijedan booking tok trenutno
 * ne čita `triage_assessments` (T905 handoff pokriva samo crvenu zastavicu -> hitno rutiranje,
 * ne obično zakazivanje), pa nema šta konkretno "zaustaviti" dok se rezultat ne pregleda. Kad
 * budući booking tok počne da čita ove rezultate, mora provjeriti `reviewed_by !== null` prije
 * upotrebe (T603 acceptance) — to ograničenje živi na strani tog budućeg čitaoca, ne ovdje.
 */
final class TriageReviewService
{
    /**
     * @throws TriageAlreadyReviewedException
     */
    public function review(TriageAssessment $assessment, User $reviewer): TriageAssessment
    {
        if ($assessment->reviewed_by !== null) {
            throw new TriageAlreadyReviewedException('Trijažni rezultat je već pregledan.');
        }

        $assessment->reviewed_by = $reviewer->id;
        $assessment->reviewed_at = CarbonImmutable::now();
        $assessment->save();

        return $assessment;
    }
}
