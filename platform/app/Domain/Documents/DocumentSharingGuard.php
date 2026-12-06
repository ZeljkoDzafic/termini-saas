<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Domain\Documents\Exceptions\DocumentNotCleanException;
use App\Models\Document;

/**
 * T207 / spec.md US-05 acceptance: "antivirusna provjera prethodi dijeljenju." Bilo koji
 * "share" tok (consent-based cross-org prikaz, patient-portal link, itd.) MORA pozvati
 * assertShareable() prije nego generise pristup — ovo je namjerno odvojeno od
 * SignedDownloadUrlIssuer (koji sluzi i za download vlastitog, jos neskeniranog uploada od
 * strane osoblja koje ga je upravo postavilo).
 */
final class DocumentSharingGuard
{
    private const string CLEAN_STATUS = 'clean';

    public function assertShareable(Document $document): void
    {
        if (! $this->canShare($document)) {
            throw DocumentNotCleanException::forDocument($document);
        }
    }

    public function canShare(Document $document): bool
    {
        return $document->malware_status === self::CLEAN_STATUS;
    }
}
