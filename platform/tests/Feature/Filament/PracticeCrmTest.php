<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Pages\CrmSettingsPage;
use App\Filament\Practice\Resources\ClientSegments\ClientSegmentResource;
use App\Filament\Practice\Resources\ClientSegments\Pages\CreateClientSegment;
use App\Filament\Practice\Resources\ClientSegments\Pages\ListClientSegments;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\EditOrganizationPatientRecord;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ViewOrganizationPatientRecord;
use App\Filament\Practice\Resources\OrganizationPatientRecords\RelationManagers\ClientNotesRelationManager;
use App\Filament\Practice\Resources\OrganizationPatientRecords\RelationManagers\LoyaltyRelationManager;
use App\Models\ClientNote;
use App\Models\ClientSegment;
use App\Models\ClientTag;
use App\Models\CrmSettings;
use App\Models\LoyaltyLedgerEntry;
use App\Models\OrganizationPatientRecord;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Panel CRM-a: oznake i pristanak u kartonu, bilješke, bodovi, segmenti i postavke.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PracticeCrmTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_record_edit_assigns_tags_and_records_marketing_consent(): void
    {
        [$practice, $record] = $this->ownerWithRecord();
        $tag = ClientTag::create(['organization_id' => $practice['organization']->id, 'name' => 'VIP', 'color' => 'success']);

        Livewire::test(EditOrganizationPatientRecord::class, ['record' => $record->getRouteKey()])
            ->fillForm(['tag_ids' => [$tag->id], 'marketing_opt_in' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $record->refresh();
        $this->assertTrue($record->marketing_opt_in);
        $this->assertNotNull($record->marketing_opt_in_at);
        $this->assertSame(1, $record->tagAssignments()->count());

        Livewire::test(EditOrganizationPatientRecord::class, ['record' => $record->getRouteKey()])
            ->fillForm(['tag_ids' => [], 'marketing_opt_in' => false])
            ->call('save');

        $record->refresh();
        $this->assertFalse($record->marketing_opt_in);
        $this->assertNull($record->marketing_opt_in_at);
        $this->assertSame(0, $record->tagAssignments()->count());
    }

    public function test_view_shows_no_show_and_block_warning(): void
    {
        [, $record] = $this->ownerWithRecord();
        $record->forceFill(['no_show_count' => 2, 'online_booking_blocked' => true])->save();

        /** @var Testable $component */
        $component = Livewire::test(ViewOrganizationPatientRecord::class, ['record' => $record->getRouteKey()]);
        $html = $component->html();
        $this->assertStringContainsString(__('growth.crm.warning_blocked'), $html);
        $this->assertStringContainsString(__('growth.crm.warning_no_shows', ['count' => 2]), $html);
    }

    public function test_notes_and_loyalty_relation_managers_work_and_respect_roles(): void
    {
        [$practice, $record] = $this->ownerWithRecord();
        $args = ['ownerRecord' => $record, 'pageClass' => ViewOrganizationPatientRecord::class];

        Livewire::test(ClientNotesRelationManager::class, $args)
            ->callAction(TestAction::make('create')->table(), ['body' => 'Voli tamniji ton', 'pinned' => true])
            ->assertHasNoActionErrors();
        $note = ClientNote::query()->firstOrFail();
        $this->assertSame('Voli tamniji ton', $note->body());
        $this->assertSame($practice['user']->id, $note->author_user_id);

        Livewire::test(LoyaltyRelationManager::class, $args)
            ->callAction(TestAction::make('award')->table(), ['points' => 40, 'note' => 'dobrodoslica'])
            ->callAction(TestAction::make('redeem')->table(), ['points' => 50])
            ->assertNotified();
        $this->assertSame(40, $record->refresh()->loyalty_points);
        $this->assertSame(1, LoyaltyLedgerEntry::query()->count(), 'unovcenje preko stanja je odbijeno');

        // Finansije ne vide klijentske bilješke; recepcija može dodijeliti bodove.
        $this->actAs($this->makeBookablePractice(Role::Finance));
        $this->assertFalse(ClientNotesRelationManager::canViewForRecord($record, ViewOrganizationPatientRecord::class));
    }

    public function test_segment_resource_saves_clean_rules_and_hides_other_tenants(): void
    {
        [$practice, $record] = $this->ownerWithRecord();
        $record->forceFill(['visit_count' => 4, 'marketing_opt_in' => true])->save();

        Livewire::test(CreateClientSegment::class)
            ->fillForm(['name' => 'Redovni', 'rules' => ['min_visits' => 3, 'marketing_only' => true, 'inactive_days' => null]])
            ->call('create')
            ->assertHasNoFormErrors();

        $segment = ClientSegment::query()->firstOrFail();
        $this->assertSame($practice['organization']->id, $segment->organization_id);
        $this->assertSame(['min_visits' => 3, 'marketing_only' => true], $segment->rules);
        Livewire::test(ListClientSegments::class)->assertCanSeeTableRecords([$segment]);

        $other = $this->makeBookablePractice();
        $this->actAs($other);
        Livewire::test(ListClientSegments::class)->assertCanNotSeeTableRecords([$segment]);

        $this->actAs($this->makeBookablePractice(Role::Dentist));
        $this->assertFalse(ClientSegmentResource::canViewAny());
    }

    public function test_settings_page_is_owner_only_and_saves(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        Livewire::test(CrmSettingsPage::class)
            ->fillForm(['loyalty_enabled' => true, 'loyalty_points_per_visit' => 25, 'loyalty_redeem_threshold' => 200, 'birthday_greeting_enabled' => true, 'birthday_bonus_points' => 5, 'no_show_block_threshold' => 3, 'no_show_window_days' => 90])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = CrmSettings::query()->where('organization_id', $practice['organization']->id)->firstOrFail();
        $this->assertTrue($settings->loyalty_enabled);
        $this->assertSame(25, $settings->loyalty_points_per_visit);
        $this->assertSame(3, $settings->no_show_block_threshold);

        $this->actAs($this->makeBookablePractice(Role::Reception));
        $this->assertFalse(CrmSettingsPage::canAccess());
    }

    /**
     * @return array{0: Practice, 1: OrganizationPatientRecord}
     */
    private function ownerWithRecord(): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Klijent Test');
        $record = app(TenantContext::class)->runFor($practice['organization']->id, fn (): OrganizationPatientRecord => OrganizationPatientRecord::create([
            'organization_id' => $practice['organization']->id, 'patient_identity_id' => $patient->id, 'status' => 'active',
        ]));

        return [$practice, $record];
    }
}
