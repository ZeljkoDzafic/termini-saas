<?php

declare(strict_types=1);

namespace App\Domain\Documents\Exceptions;

use App\Models\Document;
use RuntimeException;

/**
 * spec.md US-05 acceptance: "antivirusna provjera prethodi dijeljenju." Bacena kad se pokusa
 * dijeliti dokument ciji malware_status nije 'clean' (DocumentSharingGuard).
 */
final class DocumentNotCleanException extends RuntimeException
{
    public static function forDocument(Document $document): self
    {
        return new self(sprintf(
            'Dokument "%s" (id=%s) se ne moze dijeliti — malware_status je "%s", ocekivano "clean".',
            $document->filename,
            $document->id,
            $document->malware_status,
        ));
    }
}
