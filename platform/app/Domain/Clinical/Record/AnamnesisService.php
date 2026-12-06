<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record;

use App\Models\ClinicalNote;

/**
 * T203 — anamneza nema svoju DB tabelu (data-model.md je ne navodi kao poseban agregat); vodi
 * se kao ClinicalNote sa note_type='anamnesis', isti versioning/potpisivanje kao svaka druga
 * klinicka biljeska (Ustav §4). Ovaj servis je tanak fasadni sloj radi citljivosti poziva iz
 * aplikacije (npr. Filament forma "Anamneza" ne treba znati da je to zapravo ClinicalNote).
 */
final class AnamnesisService
{
    private const string NOTE_TYPE = 'anamnesis';

    public function __construct(
        private readonly ClinicalNoteService $notes = new ClinicalNoteService,
    ) {}

    public function record(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        string $content,
        ?string $encounterId = null,
    ): ClinicalNote {
        return $this->notes->draft(
            $organizationId,
            $patientIdentityId,
            $authorProviderId,
            self::NOTE_TYPE,
            $content,
            $encounterId,
        );
    }

    public function sign(ClinicalNote $note): ClinicalNote
    {
        return $this->notes->sign($note);
    }
}
