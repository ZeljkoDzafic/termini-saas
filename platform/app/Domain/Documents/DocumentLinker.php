<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Enums\DocumentLinkType;
use App\Models\Document;
use App\Models\DocumentLink;
use Illuminate\Support\Collection;

/**
 * T207 — document_links.linked_id je polimorfna referenca bez FK (schema.sql sekcija 10);
 * DocumentLinkType ogranicava linked_type na kliconicki kontekst koji aplikacija odobrava
 * (encounter/clinical_note/tooth_event/treatment_plan/procedure/appointment/triage_assessment).
 */
final class DocumentLinker
{
    public function link(Document $document, DocumentLinkType $type, string $linkedId): DocumentLink
    {
        return DocumentLink::create([
            'organization_id' => $document->organization_id,
            'document_id' => $document->id,
            'linked_type' => $type,
            'linked_id' => $linkedId,
        ]);
    }

    public function unlink(DocumentLink $link): void
    {
        $link->delete();
    }

    /**
     * @return Collection<int, DocumentLink>
     */
    public function linksFor(Document $document): Collection
    {
        return $document->links()->get();
    }
}
