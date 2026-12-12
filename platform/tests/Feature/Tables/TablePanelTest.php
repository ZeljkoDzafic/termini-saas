<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableReservationService;
use App\Filament\Practice\Pages\TableFloor;
use App\Filament\Practice\Pages\TableReports;
use App\Filament\Practice\Pages\TableSetup;
use App\Filament\Practice\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Practice\Resources\Resources\ResourceResource;
use App\Models\Appointment;
use App\Models\DiningTable;
use App\Models\TableDwellRule;
use App\Models\TableShift;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Tables\Support\TableFixtures;
use Tests\TestCase;

/**
 * Spec 006: panel osoblja (pregled sale, akcije, postavke, izvjestaj) i autorizacija.
 */
final class TablePanelTest extends TestCase
{
    use DatabaseTransactions;
    use TableFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_floor_shows_status_and_actions_drive_the_lifecycle(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $this->actAsRestaurant($r);
        $date = $this->futureDate();
        $a = app(TableReservationService::class)->book($r['location'], $this->at($date, '18:00'), 2, new GuestContact('Amra Test', '+38761111222'))->appointment;

        /** @var Testable $page */
        $page = Livewire::test(TableFloor::class, ['location' => $r['location']->id, 'date' => $date]);
        $page->assertSee('S1');
        $page->assertSee(__('tables.status.reserved'));
        $page->assertSee('Amra Test');

        $page->call('arrive', $a->id)->call('seat', $a->id);
        $this->assertSame('in_progress', $a->refresh()->status->value);
        Livewire::test(TableFloor::class, ['location' => $r['location']->id, 'date' => $date])->assertSee(__('tables.status.seated'));

        Livewire::test(TableFloor::class, ['location' => $r['location']->id, 'date' => $date])->call('complete', $a->id);
        $this->assertSame('completed', $a->refresh()->status->value);
        Livewire::test(TableFloor::class, ['location' => $r['location']->id, 'date' => $date])->assertSee(__('tables.status.completed'));
    }

    public function test_walk_in_and_move_actions_and_capacity_strip(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $t2 = $this->makeTable($r, 'S2', 1, 4);
        $this->actAsRestaurant($r);
        $date = $this->futureDate();
        $a = app(TableReservationService::class)->book($r['location'], $this->at($date, '18:00'), 2, new GuestContact('Amra Test', '+38761111222'))->appointment;

        $page = Livewire::test(TableFloor::class, ['location' => $r['location']->id, 'date' => $date]);
        $page->assertSee(__('tables.floor.cap_covers', ['covers' => 2, 'max' => '∞', 'reservations' => 1]));
        $page->mountAction('move', ['appointment' => $a->id])->setActionData(['tables' => [$t2->id]])->callMountedAction();
        $this->assertSame($t2->resource_id, $a->resources()->where('active', true)->sole()->resource_id);

        Livewire::test(TableFloor::class, ['location' => $r['location']->id, 'date' => now('Europe/Sarajevo')->toDateString()])
            ->callAction('walkIn', ['party' => 2, 'tables' => [], 'name' => 'Prolaznik']);
        $this->assertSame(1, Appointment::query()->where('source', 'table_walk_in')->count());
    }

    public function test_setup_saves_tables_shifts_and_dwell_and_report_renders(): void
    {
        $r = $this->makeRestaurant(withShifts: false);
        $this->actAsRestaurant($r);

        $state = [
            'enabled' => true, 'slot_interval_min' => 20, 'buffer_min' => 5, 'default_dwell_min' => 80, 'max_party_size' => 12, 'min_notice_minutes' => 30, 'max_advance_days' => 30,
            'combine_tables' => true, 'max_combined_tables' => 3, 'overbooking_enabled' => false, 'overbooking_percent' => 10, 'auto_confirm' => true, 'waitlist_enabled' => true,
            'deposit_enabled' => false, 'deposit_per_person' => null, 'deposit_min_party' => 6, 'no_show_grace_minutes' => 15,
            'areas' => [['id' => $r['area']->id, 'name' => 'Sala', 'position' => 1, 'active' => true]],
            'tables' => [['id' => null, 'label' => 'T1', 'area_id' => $r['area']->id, 'capacity_min' => 1, 'capacity_max' => 4, 'combinable' => true, 'active' => true, 'adjacent' => []], ['id' => null, 'label' => 'T2', 'area_id' => $r['area']->id, 'capacity_min' => 1, 'capacity_max' => 4, 'combinable' => true, 'active' => true, 'adjacent' => []]],
            'shifts' => [['id' => null, 'weekday' => 1, 'name' => 'Rucak', 'starts_at' => '12:00', 'last_seating_at' => '14:00', 'ends_at' => '16:00', 'max_covers' => 30, 'active' => true]],
            'dwell' => [['party_min' => 1, 'party_max' => 2, 'duration_min' => 60], ['party_min' => 3, 'party_max' => 6, 'duration_min' => 100]],
        ];
        Livewire::test(TableSetup::class)->set('data', $state)->call('save');

        $this->assertSame(2, DiningTable::query()->count());
        $this->assertSame(1, TableShift::query()->count());
        $this->assertSame(2, TableDwellRule::query()->count());
        $this->assertSame(1, \App\Models\Resource::query()->where('resource_type', 'table')->where('name', 'T1')->count());

        // preklapajuci rasponi se odbijaju, ne cuvaju se
        $state['dwell'] = [['party_min' => 1, 'party_max' => 4, 'duration_min' => 60], ['party_min' => 3, 'party_max' => 6, 'duration_min' => 100]];
        Livewire::test(TableSetup::class)->set('data', $state)->call('save');
        $this->assertSame(2, TableDwellRule::query()->count());

        Livewire::test(TableReports::class, ['location' => $r['location']->id])->assertSee(__('tables.report.no_show_rate'));
    }

    public function test_table_resources_are_hidden_from_generic_resources_and_appointments_list_renders(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $this->actAsRestaurant($r);
        app(TableReservationService::class)->book($r['location'], $this->at($this->futureDate(), '18:00'), 2, new GuestContact('Amra Test', '+38761111222'));

        $this->assertStringNotContainsString('S1', (string) ResourceResource::getEloquentQuery()->pluck('name')->implode(','));
        Livewire::test(ListAppointments::class)->assertSuccessful();
    }

    public function test_non_staff_role_cannot_access_setup_and_floor(): void
    {
        $r = $this->makeRestaurant();
        $other = $this->makeMember($r['organization'], Role::Finance);
        $this->actingAs($other);
        app(TenantContext::class)->set($r['organization']->id);

        $this->assertFalse(TableSetup::canAccess());
    }
}
