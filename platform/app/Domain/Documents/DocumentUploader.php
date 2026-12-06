<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Domain\Documents\Exceptions\ChecksumMismatchException;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * T207 / spec.md US-05: "metapodaci se čuvaju u PostgreSQL-u; fajlovi nisu u bazi." Klijent je
 * VEC uploadovao fajl direktno na storage preko PresignedUploadUrlIssuer::issue() URL-a; ovaj
 * servis samo POTVRDJUJE taj upload (cita ga preko Storage fasade da provjeri tip/velicinu/
 * checksum) i upisuje metapodatke.
 */
final class DocumentUploader
{
    public function __construct(private readonly string $disk = 's3') {}

    public function confirm(
        string $organizationId,
        string $patientIdentityId,
        ?string $uploadedByUserId,
        string $objectKey,
        string $filename,
        string $claimedMimeType,
        int $claimedSizeBytes,
        string $claimedSha256,
    ): Document {
        DocumentPolicy::assertAllowedType($claimedMimeType);
        DocumentPolicy::assertAllowedSize($claimedSizeBytes);

        $disk = Storage::disk($this->disk);

        if (! $disk->exists($objectKey)) {
            throw new RuntimeException(sprintf('Objekat "%s" ne postoji na storage disku — upload nije zavrsen.', $objectKey));
        }

        $actualSizeBytes = $disk->size($objectKey);
        DocumentPolicy::assertAllowedSize($actualSizeBytes);

        $actualSha256 = hash('sha256', (string) $disk->get($objectKey));
        $claimedSha256Normalized = strtolower(trim($claimedSha256));

        if (! hash_equals($actualSha256, $claimedSha256Normalized)) {
            throw ChecksumMismatchException::forObject($objectKey, $claimedSha256Normalized, $actualSha256);
        }

        return Document::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'uploaded_by' => $uploadedByUserId,
            'object_key' => $objectKey,
            'filename' => $filename,
            'mime_type' => $claimedMimeType,
            'size_bytes' => $actualSizeBytes,
            'sha256' => $actualSha256,
            'malware_status' => 'pending',
            'metadata' => [],
        ]);
    }
}
