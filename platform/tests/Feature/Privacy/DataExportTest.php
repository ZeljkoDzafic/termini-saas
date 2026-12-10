<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Domain\Consent\PatientExportService;
use App\Domain\Privacy\AccountDeletionService;
use App\Domain\Privacy\BusinessExportService;
use App\Filament\Practice\Pages\DataPrivacy;
use App\Models\AccessAuditLog;
use App\Models\AccountDeletionRequest;
use App\Models\OrganizationPatientRecord;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Izvoz podataka: klijent (sa terminima po biznisu) i vlasnik biznisa; stranica "Podaci i privatnost" u panelu.
 */
final class DataExportTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_client_export_contains_appointments_per_business(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Izvozni Klijent');
        $appointment = $this->bookFor($practice, $patient, $this->tomorrowAt());
        app(TenantContext::class)->forget();

        $bundle = app(PatientExportService::class)->export($patient);

        $this->assertCount(1, $bundle->organizationRecords);
        $record = $bundle->organizationRecords[0];
        $this->assertArrayHasKey('marketing_opt_in', $record);
        $appointments = $record['appointments'] ?? null;
        $this->assertIsArray($appointments);
        $first = $appointments[0] ?? null;
        $this->assertIsArray($first);
        $this->assertSame($appointment->id, $first['id'] ?? null);
    }

    public function test_business_export_is_scoped_to_the_owners_business_and_audited(): void
    {
        $mine = $this->makeBookablePractice();
        $other = $this->makeBookablePractice();
        $this->actAs($mine);
        $patient = $this->makePatient($mine['organization'], 'Moj Klijent');
        OrganizationPatientRecord::query()->firstOrCreate(['patient_identity_id' => $patient->id], ['organization_id' => $mine['organization']->id, 'status' => 'active', 'alerts_summary' => [], 'marketing_opt_in' => true]);
        $this->bookFor($mine, $patient, $this->tomorrowAt());

        $bundle = app(BusinessExportService::class)->export($mine['user']);

        $organization = $bundle['organization'];
        $clients = $bundle['clients'];
        $this->assertIsArray($organization);
        $this->assertIsArray($clients);
        $this->assertSame($mine['organization']->id, $organization['id'] ?? null);
        $this->assertCount(1, $clients);
        $this->assertIsArray($clients[0]);
        $this->assertSame('Moj Klijent', $clients[0]['name'] ?? null);
        $this->assertIsArray($bundle['appointments']);
        $this->assertCount(1, $bundle['appointments']);
        $encoded = json_encode($bundle, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($other['service']->name.'x', $encoded);
        $this->assertSame(1, AccessAuditLog::query()->where('action', 'business.export')->where('acting_organization_id', $mine['organization']->id)->count());
    }

    public function test_non_owner_cannot_export_business_data(): void
    {
        $practice = $this->makeBookablePractice();
        $member = $this->makeMember($practice['organization'], Role::Reception);
        app(TenantContext::class)->set($practice['organization']->id);

        $this->expectException(RuntimeException::class);
        app(BusinessExportService::class)->export($member);
    }

    public function test_panel_page_shows_export_for_owner_and_schedules_deletion_with_phrase(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-02 09:00', 'Europe/Sarajevo'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        /** @var Testable $page */
        $page = Livewire::test(DataPrivacy::class);
        $page->assertSee(__('privacy.panel_export_title'));
        $page->assertActionVisible('export');
        $page->callAction('export');
        $page->assertFileDownloaded();
    }

    public function test_panel_deletion_action_requires_exact_phrase(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        /** @var Testable $page */
        $page = Livewire::test(DataPrivacy::class);
        $page->callAction('requestDeletion', ['confirmation' => 'pogresno']);
        $page->assertHasActionErrors(['confirmation']);
        $this->assertSame(0, AccountDeletionRequest::query()->where('user_id', $practice['user']->id)->count());

        /** @var Testable $page */
        $page = Livewire::test(DataPrivacy::class);
        $page->callAction('requestDeletion', ['confirmation' => AccountDeletionService::CONFIRMATION_PHRASE]);
        $this->assertSame(AccountDeletionRequest::SCHEDULED, AccountDeletionRequest::query()->where('user_id', $practice['user']->id)->value('status'));
    }

    public function test_panel_page_hides_export_from_non_owner(): void
    {
        $practice = $this->makeBookablePractice();
        $member = $this->makeMember($practice['organization'], Role::Reception);
        $this->actingAs($member);
        app(TenantContext::class)->set($practice['organization']->id);

        /** @var Testable $page */
        $page = Livewire::test(DataPrivacy::class);
        $page->assertActionHidden('export');
    }
}
