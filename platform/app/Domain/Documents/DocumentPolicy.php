<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Domain\Documents\Exceptions\DocumentTooLargeException;
use App\Domain\Documents\Exceptions\UnsupportedDocumentTypeException;

/**
 * T207 / spec.md US-05 acceptance: "dozvoljeni tip, veličina i checksum se validiraju prije
 * potvrde uploada." Ova klasa nosi tip/velicinu pravila; checksum provjera je u DocumentUploader
 * (zahtijeva stvarni sadrzaj fajla, ne samo metapodatke).
 */
final class DocumentPolicy
{
    /**
     * @var list<string>
     */
    public const array ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'application/pdf',
        'application/dicom',
    ];

    public const int MAX_SIZE_BYTES = 25 * 1024 * 1024; // 25 MB — RTG/CBCT snimci mogu biti veliki, ali ne neograniceni.

    public static function assertAllowedType(string $mimeType): void
    {
        if (! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw UnsupportedDocumentTypeException::forType($mimeType);
        }
    }

    public static function assertAllowedSize(int $sizeBytes): void
    {
        if ($sizeBytes <= 0 || $sizeBytes > self::MAX_SIZE_BYTES) {
            throw DocumentTooLargeException::forSize($sizeBytes, self::MAX_SIZE_BYTES);
        }
    }
}
