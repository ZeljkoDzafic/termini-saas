<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Models\Document;
use App\Models\OrganizationPatientRecord;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Purpose;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Fotografija uz karton sa telefona (ADR-0018 `POST /staff/documents`). Za razliku od presigned
 * toka (DocumentUploader::confirm), mala slika ide kroz server: server sam provjerava da je
 * fajl stvarno slika (ne vjeruje MIME-u klijenta), pise ga na storage pod kljucem ordinacije i
 * upisuje metapodatke kroz isti DocumentUploader, sa istim provjerama tipa, velicine i checksuma.
 */
final class PatientPhotoService
{
    public const int MAX_BYTES = 12 * 1024 * 1024;

    /**
     * Gornja granica piksela PRIJE dekodiranja: mali PNG moze opisivati 30000x30000 piksela, a GD
     * bi za njega alocirao gigabajte i srusio proces (decompression bomb). 50 MP pokriva svaki
     * telefon (do ~8000x6000).
     */
    public const int MAX_PIXELS = 50_000_000;

    public function __construct(
        private readonly DocumentUploader $uploader,
        private readonly AuditLogger $audit,
    ) {}

    public function store(OrganizationPatientRecord $record, UploadedFile $file, ?string $userId, ?string $note = null): Document
    {
        $path = $file->getRealPath();
        $info = $path !== false ? @getimagesize($path) : false;
        $mime = is_array($info) ? $info['mime'] : '';

        if (! in_array($mime, ['image/jpeg', 'image/png'], true) || $file->getSize() > self::MAX_BYTES) {
            throw new InvalidArgumentException('Dozvoljene su samo JPEG i PNG fotografije do 12 MB.');
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Slika ima previse piksela.');
        }

        // Ponovno kodiranje kroz GD: iz fajla ostaju samo pikseli. Uklanja EXIF (lokacija, uredjaj)
        // i bilo kakav sadrzaj prikacen uz sliku (poliglot fajlovi), pa slika smije u prikaz i
        // prije nego postoji antivirusni skener (malware_status ostaje `pending`, uz oznaku
        // `sanitized` u metapodacima).
        $image = @imagecreatefromstring((string) file_get_contents((string) $path));

        if ($image === false) {
            throw new InvalidArgumentException('Fajl nije ispravna slika.');
        }

        ob_start();
        $mime === 'image/png' ? imagepng($image, null, 6) : imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        $extension = $mime === 'image/png' ? 'png' : 'jpg';
        $key = sprintf('organizations/%s/patients/%s/photos/%s.%s', $record->organization_id, $record->patient_identity_id, Str::uuid(), $extension);

        Storage::disk('s3')->put($key, $bytes);

        $document = $this->uploader->confirm(
            organizationId: $record->organization_id,
            patientIdentityId: $record->patient_identity_id,
            uploadedByUserId: $userId,
            objectKey: $key,
            filename: 'foto-'.now()->format('Ymd-His').'.'.$extension,
            claimedMimeType: $mime,
            claimedSizeBytes: strlen($bytes),
            claimedSha256: hash('sha256', $bytes),
        );

        if ($note !== null && trim($note) !== '') {
            $document->forceFill(['metadata' => ['note' => mb_substr(trim($note), 0, 300), 'source' => 'mobile', 'sanitized' => true]])->save();
        } else {
            $document->forceFill(['metadata' => ['source' => 'mobile', 'sanitized' => true]])->save();
        }

        $this->audit->record(new AuditEvent(
            action: 'document.photo_uploaded',
            resourceType: 'documents',
            resourceId: $document->id,
            patientIdentityId: $record->patient_identity_id,
            purpose: Purpose::Treatment->value,
            consentGrantId: null,
            result: 'success',
            context: ['size' => strlen($bytes), 'mime' => $mime],
            actorUserId: $userId,
            actingOrganizationId: $record->organization_id,
        ));

        return $document;
    }
}
