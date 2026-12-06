<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record;

use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\ClinicalRecordStatus;
use App\Models\ClinicalNote;
use Carbon\CarbonImmutable;

/**
 * T204 — draft → signed sa signed_at i autorom. Ustav §4: potpisana bilješka se ne mijenja;
 * korekcija je nova verzija sa supersedes_id (vidi correct(), delegira na VersionedRecordService).
 */
final class ClinicalNoteService
{
    public function __construct(
        private readonly VersionedRecordService $versioned = new VersionedRecordService,
    ) {}

    public function draft(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        string $noteType,
        string $content,
        ?string $encounterId = null,
    ): ClinicalNote {
        ClinicalEventMetadata::assertComplete($organizationId, $authorProviderId, CarbonImmutable::now());

        return ClinicalNote::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'encounter_id' => $encounterId,
            'author_provider_id' => $authorProviderId,
            'note_type' => $noteType,
            'content_enc' => EncryptedBinary::encrypt($content),
            'status' => ClinicalRecordStatus::Draft,
        ]);
    }

    /**
     * Potpisivanje je jednosmjerno (spec.md US-03) — baca ako biljeska vec nije 'draft'
     * (vec potpisana/ispravljena/pogresno unesena).
     */
    public function sign(ClinicalNote $note): ClinicalNote
    {
        $this->versioned->assertMutable($note, 'status');

        $note->status = ClinicalRecordStatus::Signed;
        $note->signed_at = CarbonImmutable::now();
        $note->save();

        return $note;
    }

    /**
     * Korekcija potpisane biljeske: NOVI red sa supersedes_id, original ostaje nepromijenjen u
     * bazi osim status kolone (vidi VersionedRecordService::correct()).
     */
    public function correct(ClinicalNote $signedNote, string $newContent, string $authorProviderId): ClinicalNote
    {
        ClinicalEventMetadata::assertComplete($signedNote->organization_id, $authorProviderId, CarbonImmutable::now());

        /** @var ClinicalNote $newVersion */
        $newVersion = $this->versioned->correct(
            $signedNote,
            [
                'content_enc' => EncryptedBinary::encrypt($newContent),
                'author_provider_id' => $authorProviderId,
                'signed_at' => CarbonImmutable::now(),
            ],
            'status',
            ClinicalRecordStatus::Signed,
        );

        return $newVersion;
    }

    public function decryptContent(ClinicalNote $note): ?string
    {
        // content_enc nema cast (vidi komentar u ClinicalNote.php) — moze biti PHP string
        // (netom kreiran model) ili PDO stream resurs (model ponovo ucitan iz baze);
        // EncryptedBinary::decrypt() rukuje oba slucaja.
        return EncryptedBinary::decrypt($note->content_enc);
    }
}
