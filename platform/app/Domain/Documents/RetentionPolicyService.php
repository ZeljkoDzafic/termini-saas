<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Models\Document;
use Carbon\CarbonImmutable;

/**
 * README.md: "Medicinski zapis se ne briše fizički; ispravke se verzionišu."
 * docs/security/SECURITY-PRIVACY.md § Retention i brisanje: "Soft-delete nije dovoljan model za
 * kliničku korekciju... Pravo na brisanje se procjenjuje naspram zakonske obaveze čuvanja."
 *
 * documents tabela (schema.sql sekcija 10) NEMA `deleted_at` ni status kolonu — retention stanje
 * se zato cuva u `metadata` jsonb. Ova klasa NIKAD ne poziva Document::delete() ni bilo koji
 * DELETE upit; fizicko uklanjanje (ako ikad zakonski dozvoljeno) je poseban, rucno odobren ops
 * proces van ovog servisa.
 */
final class RetentionPolicyService
{
    public function markForDeletion(Document $document, string $reason, ?CarbonImmutable $retainUntil = null): Document
    {
        $metadata = $document->metadata ?? [];
        $metadata['retention'] = [
            'status' => 'marked_for_deletion',
            'reason' => $reason,
            'marked_at' => CarbonImmutable::now()->toIso8601String(),
            'retain_until' => $retainUntil?->toIso8601String(),
        ];

        $document->metadata = $metadata;
        $document->save();

        return $document;
    }

    public function restore(Document $document): Document
    {
        $metadata = $document->metadata ?? [];
        unset($metadata['retention']);

        $document->metadata = $metadata;
        $document->save();

        return $document;
    }

    /**
     * Fail-safe po dizajnu: bez eksplicitnog retain_until, dokument se NIKAD ne smatra
     * "spremnim" za fizicko uklanjanje — odsustvo podatka nikad ne implicira dozvolu za brisanje.
     */
    public function isEligibleForPhysicalRemoval(Document $document): bool
    {
        $retention = ($document->metadata ?? [])['retention'] ?? null;

        if (! is_array($retention) || ($retention['status'] ?? null) !== 'marked_for_deletion') {
            return false;
        }

        $retainUntil = $retention['retain_until'] ?? null;

        if ($retainUntil === null) {
            return false;
        }

        // $retainUntil dolazi iz proizvoljnog metadata jsonb polja (mixed) — uvijek je ISO8601
        // string koji markForDeletion() gore upisuje.
        // @phpstan-ignore-next-line cast.string
        return CarbonImmutable::parse((string) $retainUntil)->isPast();
    }

    /**
     * Biljezi da je dokument ostao oznacen za uklanjanje i da mu je retain_until prosao.
     * NE brise i NE mijenja `status` (isEligibleForPhysicalRemoval() mora ostati tacno);
     * samo ostavlja vidljiv trag za ops proces. Idempotentno: vraca false ako je vec zabiljezeno
     * ili dokument nije pravo spreman.
     */
    public function flagEligible(Document $document): bool
    {
        if (! $this->isEligibleForPhysicalRemoval($document)) {
            return false;
        }

        $metadata = $document->metadata ?? [];
        $retention = $metadata['retention'] ?? null;

        if (! is_array($retention) || isset($retention['eligible_flagged_at'])) {
            return false;
        }

        $retention['eligible_flagged_at'] = CarbonImmutable::now()->toIso8601String();
        $metadata['retention'] = $retention;
        $document->metadata = $metadata;
        $document->save();

        return true;
    }
}
