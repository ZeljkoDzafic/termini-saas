<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Domain\Documents\DocumentSharingGuard;
use App\Domain\Documents\DocumentUploader;
use App\Domain\Documents\Exceptions\ChecksumMismatchException;
use App\Domain\Documents\Exceptions\DocumentNotCleanException;
use App\Domain\Documents\Exceptions\DocumentTooLargeException;
use App\Domain\Documents\Exceptions\UnsupportedDocumentTypeException;
use App\Domain\Documents\MalwareScanQueue;
use App\Domain\Documents\PresignedUploadUrlIssuer;
use App\Domain\Documents\SignedDownloadUrlIssuer;
use App\Models\Document;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

/**
 * T207 / spec.md US-05 acceptance testovi za DocumentUploader, DocumentPolicy,
 * DocumentSharingGuard, MalwareScanQueue, PresignedUploadUrlIssuer i SignedDownloadUrlIssuer.
 *
 * Storage::fake('s3') se koristi svuda — testovi NIKAD ne smiju pogoditi stvarni MinIO ni
 * ClamAV (AGENTS.md "Environment"); MalwareScanQueue je cist state-transition servis (nema IO),
 * pa ga testiramo direktno bez queue/job infrastrukture.
 */
final class DocumentUploadTest extends TestCase
{
    use DatabaseTransactions;

    public function test_disallowed_mime_type_is_rejected_before_confirming_upload(): void
    {
        Storage::fake('s3');
        [$organization, $patientIdentity] = $this->makeTenant();

        $uploader = new DocumentUploader('s3');

        $this->expectException(UnsupportedDocumentTypeException::class);

        $uploader->confirm(
            organizationId: $organization->id,
            patientIdentityId: $patientIdentity->id,
            uploadedByUserId: null,
            objectKey: 'organizations/'.$organization->id.'/documents/'.Str::uuid().'.exe',
            filename: 'malicious.exe',
            claimedMimeType: 'application/x-msdownload',
            claimedSizeBytes: 1024,
            claimedSha256: str_repeat('a', 64),
        );

        // Odbijanje mora biti prije bilo kakvog citanja sa diska.
        Storage::disk('s3')->assertMissing('organizations/'.$organization->id.'/documents/anything');
        $this->assertSame(0, Document::withoutTenantScope()->count());
    }

    public function test_oversized_declared_size_is_rejected(): void
    {
        Storage::fake('s3');
        [$organization, $patientIdentity] = $this->makeTenant();

        $uploader = new DocumentUploader('s3');

        $this->expectException(DocumentTooLargeException::class);

        $uploader->confirm(
            organizationId: $organization->id,
            patientIdentityId: $patientIdentity->id,
            uploadedByUserId: null,
            objectKey: 'organizations/'.$organization->id.'/documents/'.Str::uuid().'.pdf',
            filename: 'rtg.pdf',
            claimedMimeType: 'application/pdf',
            claimedSizeBytes: 25 * 1024 * 1024 + 1, // 1 B preko dozvoljenog maksimuma (DocumentPolicy::MAX_SIZE_BYTES).
            claimedSha256: str_repeat('a', 64),
        );

        $this->assertSame(0, Document::withoutTenantScope()->count());
    }

    public function test_checksum_mismatch_between_declared_and_actual_is_rejected(): void
    {
        Storage::fake('s3');
        [$organization, $patientIdentity] = $this->makeTenant();

        $objectKey = 'organizations/'.$organization->id.'/documents/'.Str::uuid().'.pdf';
        $content = '%PDF-1.4 stvaran sadrzaj fajla za checksum test';
        Storage::disk('s3')->put($objectKey, $content);

        $wrongChecksum = hash('sha256', 'ovo definitivno nije stvarni sadrzaj');
        $this->assertNotSame(hash('sha256', $content), $wrongChecksum);

        $uploader = new DocumentUploader('s3');

        $this->expectException(ChecksumMismatchException::class);

        $uploader->confirm(
            organizationId: $organization->id,
            patientIdentityId: $patientIdentity->id,
            uploadedByUserId: null,
            objectKey: $objectKey,
            filename: 'rtg.pdf',
            claimedMimeType: 'application/pdf',
            claimedSizeBytes: strlen($content),
            claimedSha256: $wrongChecksum,
        );
    }

    public function test_valid_upload_is_confirmed_and_stored_with_pending_malware_status(): void
    {
        Storage::fake('s3');
        [$organization, $patientIdentity] = $this->makeTenant();

        $objectKey = 'organizations/'.$organization->id.'/documents/'.Str::uuid().'.pdf';
        $content = '%PDF-1.4 stvaran sadrzaj validnog fajla';
        Storage::disk('s3')->put($objectKey, $content);

        $uploader = new DocumentUploader('s3');

        $document = $uploader->confirm(
            organizationId: $organization->id,
            patientIdentityId: $patientIdentity->id,
            uploadedByUserId: null,
            objectKey: $objectKey,
            filename: 'rtg.pdf',
            claimedMimeType: 'application/pdf',
            claimedSizeBytes: strlen($content),
            claimedSha256: hash('sha256', $content),
        );

        $this->assertSame('pending', $document->malware_status);
        $this->assertSame(hash('sha256', $content), $document->sha256);
        $this->assertSame(strlen($content), $document->size_bytes);
        $this->assertSame($objectKey, $document->object_key);
    }

    public function test_document_with_pending_malware_status_is_not_shareable(): void
    {
        $document = $this->makeDocument(malwareStatus: 'pending');

        $guard = new DocumentSharingGuard;

        $this->assertFalse($guard->canShare($document));

        $this->expectException(DocumentNotCleanException::class);
        $guard->assertShareable($document);
    }

    public function test_document_marked_infected_is_not_shareable(): void
    {
        $document = $this->makeDocument(malwareStatus: 'pending');

        (new MalwareScanQueue)->markInfected($document);
        $document->refresh();

        $this->assertSame('infected', $document->malware_status);

        $guard = new DocumentSharingGuard;
        $this->assertFalse($guard->canShare($document));

        $this->expectException(DocumentNotCleanException::class);
        $guard->assertShareable($document);
    }

    public function test_document_marked_clean_becomes_shareable(): void
    {
        $document = $this->makeDocument(malwareStatus: 'pending');

        (new MalwareScanQueue)->markClean($document);
        $document->refresh();

        $this->assertSame('clean', $document->malware_status);

        $guard = new DocumentSharingGuard;
        $this->assertTrue($guard->canShare($document));

        // Ne smije baciti izuzetak.
        $guard->assertShareable($document);
        $this->addToAssertionCount(1);
    }

    /**
     * DOKUMENTOVANI NALAZ (ne bug): SignedDownloadUrlIssuer namjerno NE provjerava
     * malware_status — vidi docblock klase: koristi se i za download vlastitog, jos
     * neskeniranog uploada od strane osoblja koje ga je upravo postavilo. Zastita za "share"
     * tokove je namjerno odvojena u DocumentSharingGuard (koja MORA biti pozvana prije bilo kog
     * deljenja/cross-context pristupa). Ovaj test dokazuje stvarno ponasanje da acceptance
     * kriterij #4 iz zadatka ne bude tiho pretpostavljen za SignedDownloadUrlIssuer.
     */
    public function test_signed_download_url_issuer_does_not_gate_on_malware_status_by_design(): void
    {
        $pendingDocument = $this->makeDocument(malwareStatus: 'pending');
        $infectedDocument = $this->makeDocument(malwareStatus: 'pending');
        (new MalwareScanQueue)->markInfected($infectedDocument);
        $infectedDocument->refresh();

        $issuer = new SignedDownloadUrlIssuer('s3');

        $pendingResult = $issuer->issue($pendingDocument);
        $infectedResult = $issuer->issue($infectedDocument);

        $this->assertNotSame('', $pendingResult['url']);
        $this->assertNotSame('', $infectedResult['url']);
    }

    public function test_presigned_upload_url_issuer_returns_signed_url_without_accepting_raw_file_bytes(): void
    {
        [$organization] = $this->makeTenant();

        $issuer = new PresignedUploadUrlIssuer('s3');

        $result = $issuer->issue(
            organizationId: $organization->id,
            filename: 'rtg.pdf',
            mimeType: 'application/pdf',
            expectedSizeBytes: 1024,
        );

        $this->assertStringStartsWith('organizations/'.$organization->id.'/documents/', $result['object_key']);
        $this->assertStringContainsString('signature=', $result['url']);
        $this->assertStringContainsString('expires=', $result['url']);

        // Servis prima samo metapodatke (naziv/tip/ocekivana velicina) — nikad sam sadrzaj
        // fajla. Ovo dokazuje da klijent salje bajtove direktno na storage preko potpisanog
        // URL-a, a ne kroz aplikacioni server (spec.md US-05).
        $parameters = (new ReflectionMethod($issuer, 'issue'))->getParameters();
        $parameterNames = array_map(static fn ($p) => $p->getName(), $parameters);

        $this->assertSame(['organizationId', 'filename', 'mimeType', 'expectedSizeBytes'], $parameterNames);
    }

    public function test_presigned_upload_url_issuer_rejects_disallowed_type_before_issuing_url(): void
    {
        [$organization] = $this->makeTenant();

        $issuer = new PresignedUploadUrlIssuer('s3');

        $this->expectException(UnsupportedDocumentTypeException::class);

        $issuer->issue(
            organizationId: $organization->id,
            filename: 'malicious.exe',
            mimeType: 'application/x-msdownload',
            expectedSizeBytes: 1024,
        );
    }

    /**
     * @return array{0: Organization, 1: PatientIdentity}
     */
    private function makeTenant(): array
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija Dokumenti '.Str::random(6).' d.o.o.',
            'public_name' => 'Ordinacija Dokumenti',
            'country_code' => 'BA',
        ]);

        $patientIdentity = PatientIdentity::create([]);

        app(TenantContext::class)->set($organization->id);

        return [$organization, $patientIdentity];
    }

    private function makeDocument(string $malwareStatus): Document
    {
        [$organization, $patientIdentity] = $this->makeTenant();

        return Document::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patientIdentity->id,
            'uploaded_by' => null,
            'object_key' => 'organizations/'.$organization->id.'/documents/'.Str::uuid().'.pdf',
            'filename' => 'rtg.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'sha256' => str_repeat('a', 64),
            'malware_status' => $malwareStatus,
            'metadata' => [],
        ]);
    }
}
