<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Domain\Documents\RetentionPolicyService;
use App\Domain\Documents\RetentionReport;
use App\Domain\Privacy\AccountDeletionService;
use App\Filament\Platform\Pages\RetentionOverview;
use App\Models\Document;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Retention: izvjestaj i admin pregled retentiona (samo brojevi), plus dokaz da retention i brisanje
 * klijentskog naloga (brisanje naloga) ne ulaze u konflikt: brisanje naloga ne dira dokument biznisa ni
 * njegovu retention oznaku, a retention prolaz ne dira nalog.
 */
final class DocumentRetentionReportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantContext::class)->forget();
    }

    public function test_report_counts_per_practice_and_never_names_files_or_patients(): void
    {
        [$org, $patient, $doc] = $this->markedDocument(CarbonImmutable::now()->subDay());
        $this->markedDocument(CarbonImmutable::now()->addYear());

        $row = $this->rowFor($org->id);
        $this->assertSame(1, $row['marked']);
        $this->assertSame(1, $row['eligible']);
        $this->assertSame(0, $row['flagged']);

        Artisan::call('documents:retention-report', ['--json' => true]);
        $output = Artisan::output();
        $this->assertStringNotContainsString('nalaz.pdf', $output);
        $this->assertStringNotContainsString($patient->id, $output);
        $this->assertStringNotContainsString($doc->object_key, $output);
    }

    public function test_report_keeps_tenants_apart(): void
    {
        [$orgA] = $this->markedDocument(CarbonImmutable::now()->subDay());
        [$orgB] = $this->markedDocument(null);

        $this->assertSame(1, $this->rowFor($orgA->id)['eligible']);
        $this->assertSame(0, $this->rowFor($orgB->id)['eligible'], 'Bez retain_until nikad nije spreman.');
    }

    public function test_only_platform_admin_sees_the_overview(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('platform'));
        [$org] = $this->markedDocument(CarbonImmutable::now()->subDay());

        $this->actingAs(User::query()->create(['email' => 'ret-'.uniqid().'@example.test'])->refresh(), 'web');
        $this->assertFalse(RetentionOverview::canAccess());

        $admin = User::query()->create(['email' => 'ret-admin-'.uniqid().'@example.test', 'is_platform_admin' => true])->refresh();
        $this->actingAs($admin, 'web');
        $this->assertTrue(RetentionOverview::canAccess());
        Livewire::test(RetentionOverview::class)->assertSee($org->public_name);
    }

    public function test_scheduler_runs_retention_review_in_dry_run_by_default(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e): bool => str_contains((string) $e->command, 'documents:retention-review'));

        $this->assertCount(1, $events);
        $this->assertStringNotContainsString('--apply', (string) $events->first()?->command);
    }

    public function test_account_deletion_and_retention_do_not_conflict(): void
    {
        [$org, $patient, $document] = $this->markedDocument(CarbonImmutable::now()->subDay());
        $user = User::query()->create(['email' => 'ret-pac-'.uniqid().'@example.test', 'password_hash' => bcrypt('x')])->refresh();
        $patient->forceFill(['user_id' => $user->id])->save();

        $service = app(AccountDeletionService::class);
        $service->scheduleForUser($user, 'portal');
        $this->travel(AccountDeletionService::graceDays() + 1)->days();
        $this->assertSame(1, $service->processDue());
        $this->travelBack();

        // Brisanje naloga ne dira dokument biznisa ni njegovu retention oznaku.
        $this->assertNull($user->refresh()->email);
        $this->assertSame($patient->id, DB::table('documents')->where('id', $document->id)->value('patient_identity_id'));
        $this->assertSame('marked_for_deletion', $this->retention($document)['status']);

        // Retention prolaz poslije brisanja naloga i dalje radi, samo oznacava i nikad ne brise.
        Artisan::call('documents:retention-review', ['--apply' => true]);
        $this->assertNotNull($this->retention($document)['eligible_flagged_at'] ?? null);
        $this->assertSame(1, DB::table('documents')->where('id', $document->id)->count());
        $this->assertSame(1, DB::table('patient_identities')->where('id', $patient->id)->count(), 'Identitet na koji se dokument oslanja ostaje.');

        // I obrnuto: prolaz ne vraca nalog niti dira korisnika.
        $this->assertNull($user->refresh()->email);
    }

    /** @return array{0: Organization, 1: PatientIdentity, 2: Document} */
    private function markedDocument(?CarbonImmutable $retainUntil): array
    {
        $org = Organization::create(['legal_name' => 'Retention '.uniqid(), 'public_name' => 'Retention '.uniqid(), 'country_code' => 'BA', 'status' => 'active']);
        $patient = PatientIdentity::create([]);

        $document = DB::transaction(function () use ($org, $patient, $retainUntil): Document {
            app(SetsPostgresTenantVariable::class)->set($org->id);

            return app(TenantContext::class)->runFor($org->id, function () use ($org, $patient, $retainUntil): Document {
                $document = Document::create([
                    'organization_id' => $org->id,
                    'patient_identity_id' => $patient->id,
                    'object_key' => 'organizations/'.$org->id.'/documents/'.Str::uuid().'.pdf',
                    'filename' => 'nalaz.pdf',
                    'mime_type' => 'application/pdf',
                    'size_bytes' => 13,
                    'sha256' => hash('sha256', 'x'),
                    'malware_status' => 'clean',
                    'metadata' => [],
                ]);
                app(RetentionPolicyService::class)->markForDeletion($document, 'test', $retainUntil);

                return $document;
            });
        });

        return [$org, $patient, $document];
    }

    /** @return array<string, mixed> */
    private function retention(Document $document): array
    {
        $raw = DB::table('documents')->where('id', $document->id)->value('metadata');
        /** @var array<string, mixed> $metadata */
        $metadata = is_string($raw) ? (array) json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];
        $retention = $metadata['retention'] ?? null;

        /** @var array<string, mixed> $result */
        $result = is_array($retention) ? $retention : [];

        return $result;
    }

    /** @return array{organization_id: string, organization: string, marked: int, eligible: int, flagged: int, next_retain_until: string|null} */
    private function rowFor(string $organizationId): array
    {
        foreach (app(RetentionReport::class)->rows() as $row) {
            if ($row['organization_id'] === $organizationId) {
                return $row;
            }
        }

        $this->fail('Biznis nije u izvjestaju.');
    }
}
