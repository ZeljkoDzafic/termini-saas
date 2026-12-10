<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Domain\Documents\RetentionPolicyService;
use App\Models\Document;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * documents:retention-review: dry-run je podrazumijevan, --apply samo oznacava (nikad ne brise),
 * a radi po biznisima (RLS) bez miksanja tenanta.
 */
final class DocumentRetentionReviewTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantContext::class)->forget();
    }

    public function test_default_run_is_dry_run_and_changes_nothing(): void
    {
        $expired = $this->markedDocument(CarbonImmutable::now()->subDay());

        $this->artisanCommand('documents:retention-review')
            ->expectsOutputToContain('(dry-run): spremno za uklanjanje 1')
            ->assertSuccessful();

        $this->assertNull($this->retention($expired)['eligible_flagged_at'] ?? null);
        $this->assertSame(1, DB::table('documents')->where('id', $expired->id)->count());
    }

    public function test_apply_flags_only_expired_marked_documents_and_never_deletes(): void
    {
        $expired = $this->markedDocument(CarbonImmutable::now()->subDay());
        $future = $this->markedDocument(CarbonImmutable::now()->addYear());
        $noDate = $this->markedDocument(null);
        $unmarked = $this->document();
        $otherOrgExpired = $this->markedDocument(CarbonImmutable::now()->subWeek());

        $this->artisanCommand('documents:retention-review', ['--apply' => true])
            ->expectsOutputToContain('apply')
            ->assertSuccessful();

        $this->assertNotNull($this->retention($expired)['eligible_flagged_at'] ?? null);
        $this->assertNotNull($this->retention($otherOrgExpired)['eligible_flagged_at'] ?? null);
        $this->assertNull($this->retention($future)['eligible_flagged_at'] ?? null, 'retain_until u buducnosti.');
        $this->assertNull($this->retention($noDate)['eligible_flagged_at'] ?? null, 'bez retain_until nikad nije spreman (fail-safe).');
        $this->assertArrayNotHasKey('retention', $this->metadata($unmarked));

        // Status ostaje marked_for_deletion i nijedan red nije obrisan.
        $this->assertSame('marked_for_deletion', $this->retention($expired)['status']);
        $this->assertSame(5, DB::table('documents')->whereIn('id', [$expired->id, $future->id, $noDate->id, $unmarked->id, $otherOrgExpired->id])->count());

        // Svaki oznaceni dokument ima audit trag u SVOJOJ biznisu.
        foreach ([$expired, $otherOrgExpired] as $doc) {
            $this->assertSame(1, DB::table('access_audit_logs')
                ->where('action', 'document.retention.eligible_flagged')
                ->where('resource_id', $doc->id)
                ->where('acting_organization_id', $doc->organization_id)
                ->count());
        }
    }

    public function test_apply_is_idempotent(): void
    {
        $expired = $this->markedDocument(CarbonImmutable::now()->subDay());

        $this->artisanCommand('documents:retention-review', ['--apply' => true])->assertSuccessful();
        $first = $this->retention($expired)['eligible_flagged_at'];

        $this->artisanCommand('documents:retention-review', ['--apply' => true])
            ->expectsOutputToContain('novo oznaceno 0')
            ->assertSuccessful();

        $this->assertSame($first, $this->retention($expired)['eligible_flagged_at']);
        $this->assertSame(1, DB::table('access_audit_logs')
            ->where('action', 'document.retention.eligible_flagged')
            ->where('resource_id', $expired->id)
            ->count());
    }

    public function test_scheduler_runs_the_command_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'documents:retention-review'));

        $this->assertCount(1, $events);
        $this->assertStringNotContainsString('--apply', (string) $events->first()?->command, 'Scheduler je dry-run dok RETENTION_APPLY nije ukljucen.');
    }

    private function markedDocument(?CarbonImmutable $retainUntil): Document
    {
        $document = $this->document();

        return DB::transaction(function () use ($document, $retainUntil): Document {
            app(SetsPostgresTenantVariable::class)->set($document->organization_id);

            return app(TenantContext::class)->runFor($document->organization_id, function () use ($document, $retainUntil): Document {
                app(RetentionPolicyService::class)->markForDeletion($document, 'test', $retainUntil);

                return $document;
            });
        });
    }

    private function document(): Document
    {
        $org = Organization::create(['legal_name' => 'Retention '.uniqid(), 'public_name' => 'Retention', 'country_code' => 'BA', 'status' => 'active']);
        $patient = PatientIdentity::create([]);

        return DB::transaction(function () use ($org, $patient): Document {
            app(SetsPostgresTenantVariable::class)->set($org->id);

            return app(TenantContext::class)->runFor($org->id, fn (): Document => Document::create([
                'organization_id' => $org->id,
                'patient_identity_id' => $patient->id,
                'object_key' => 'organizations/'.$org->id.'/documents/'.Str::uuid().'.pdf',
                'filename' => 'nalaz.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => 13,
                'sha256' => hash('sha256', 'x'),
                'malware_status' => 'clean',
                'metadata' => [],
            ]));
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function metadata(Document $document): array
    {
        $raw = DB::table('documents')->where('id', $document->id)->value('metadata');
        /** @var array<string, mixed> $metadata */
        $metadata = is_string($raw) ? (array) json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];

        return $metadata;
    }

    /**
     * @return array<string, mixed>
     */
    private function retention(Document $document): array
    {
        $retention = $this->metadata($document)['retention'] ?? [];
        /** @var array<string, mixed> $result */
        $result = is_array($retention) ? $retention : [];

        return $result;
    }
}
