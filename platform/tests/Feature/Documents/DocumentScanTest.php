<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Domain\Documents\ClamAvScanner;
use App\Jobs\ScanDocument;
use App\Models\Document;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Antivirus tok: novi dokument ide na skeniranje; cist -> clean, zarazen -> infected,
 * skener nedostupan -> ostaje pending (fail-closed).
 */
final class DocumentScanTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        app(TenantContext::class)->forget();
    }

    public function test_new_document_is_queued_for_scan_only_when_enabled(): void
    {
        Bus::fake([ScanDocument::class]);

        config(['services.clamav.enabled' => false]);
        $this->document();
        Bus::assertNotDispatched(ScanDocument::class);

        config(['services.clamav.enabled' => true]);
        $doc = $this->document();
        Bus::assertDispatched(ScanDocument::class, fn (ScanDocument $job): bool => $job->documentId === $doc->id && $job->organizationId === $doc->organization_id);
    }

    public function test_scan_marks_clean_infected_or_leaves_pending(): void
    {
        config(['services.clamav.enabled' => false]);

        foreach ([['clean', true], ['infected', false], ['pending', null]] as [$expected, $verdict]) {
            $doc = $this->document();
            $this->app->instance(ClamAvScanner::class, new class($verdict) extends ClamAvScanner
            {
                public function __construct(private readonly ?bool $verdict)
                {
                    parent::__construct('none', 0);
                }

                public function isClean(string $bytes): bool
                {
                    return $this->verdict ?? throw new RuntimeException('ClamAV nije dostupan.');
                }
            });

            try {
                app()->call([new ScanDocument($doc->id, $doc->organization_id), 'handle']);
            } catch (RuntimeException) {
                // Nedostupan skener: posao pada (red ga ponavlja), dokument ostaje pending.
            }

            $this->assertSame($expected, DB::table('documents')->where('id', $doc->id)->value('malware_status'), $expected);
        }
    }

    private function document(): Document
    {
        $org = Organization::create(['legal_name' => 'Skener '.uniqid(), 'public_name' => 'Skener', 'country_code' => 'BA', 'status' => 'active']);
        $patient = PatientIdentity::create([]);
        $key = 'organizations/'.$org->id.'/documents/'.Str::uuid().'.pdf';
        Storage::disk('s3')->put($key, '%PDF-1.4 test');

        return DB::transaction(function () use ($org, $patient, $key): Document {
            app(SetsPostgresTenantVariable::class)->set($org->id);

            return app(TenantContext::class)->runFor($org->id, fn (): Document => Document::create([
                'organization_id' => $org->id,
                'patient_identity_id' => $patient->id,
                'object_key' => $key,
                'filename' => 'nalaz.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => 13,
                'sha256' => hash('sha256', '%PDF-1.4 test'),
                'malware_status' => 'pending',
                'metadata' => [],
            ]));
        });
    }
}
