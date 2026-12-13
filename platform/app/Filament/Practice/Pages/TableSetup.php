<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Tables\TableRuleException;
use App\Domain\Tables\TableSetupService;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Filament\Practice\Support\TableBookingScope;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Postavljanje sale (spec 006): ukljucivanje rezervacije stola, pravila (interval, buffer, max drustvo, overbooking, depozit), zone, stolovi sa
 * susjedima, smjene i trajanje boravka po velicini drustva. Samo vlasnik biznisa. Sve ide kroz TableSetupService (jedna transakcija, audit).
 */
class TableSetup extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.practice.pages.table-setup';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?string $slug = 'stolovi-postavke';

    protected static ?int $navigationSort = 9;

    public ?string $locationId = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('tables.admin.setup_nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('tables.admin.setup_title');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess() && TableBookingScope::enabled();
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null
            && in_array(Role::OwnerAdmin, app(TenantMembershipChecker::class)->activeRoles($user, $org), true);
    }

    public function mount(): void
    {
        $locations = PracticeOptions::locations();
        $this->locationId = array_key_first($locations);
        $this->loadLocation();
    }

    public function updatedLocationId(): void
    {
        $this->loadLocation();
    }

    private function loadLocation(): void
    {
        $location = $this->location();
        $this->formSchema()->fill($location instanceof Location ? app(TableSetupService::class)->load($location) : []);
    }

    private function location(): ?Location
    {
        if ($this->locationId === null || ! array_key_exists($this->locationId, PracticeOptions::locations())) {
            return null;
        }

        $location = Location::query()->find($this->locationId);

        return $location instanceof Location ? $location : null;
    }

    private function formSchema(): Schema
    {
        $schema = $this->getSchema('form');
        assert($schema instanceof Schema);

        return $schema;
    }

    public function form(Schema $schema): Schema
    {
        $areas = fn (): array => DiningArea::query()->where('location_id', $this->locationId)->orderBy('position')->orderBy('name')->pluck('name', 'id')->all();
        $tables = fn (): array => DiningTable::query()->where('location_id', $this->locationId)->naturalLabelOrder()->pluck('label', 'id')->all();
        $weekdays = [1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday', 5 => 'friday', 6 => 'saturday', 7 => 'sunday'];

        return $schema->statePath('data')->components([
            Section::make(PracticeLang::t('tables.admin.section_general'))->columns(2)->schema([
                Toggle::make('enabled')->label(PracticeLang::t('tables.admin.enabled'))->helperText(PracticeLang::t('tables.admin.enabled_help'))->columnSpanFull(),
                TextInput::make('slot_interval_min')->label(PracticeLang::t('tables.admin.slot_interval'))->numeric()->integer()->minValue(5)->maxValue(120)->required(),
                TextInput::make('buffer_min')->label(PracticeLang::t('tables.admin.buffer'))->numeric()->integer()->minValue(0)->maxValue(120)->required(),
                TextInput::make('default_dwell_min')->label(PracticeLang::t('tables.admin.default_dwell'))->numeric()->integer()->minValue(15)->maxValue(480)->required(),
                TextInput::make('max_party_size')->label(PracticeLang::t('tables.admin.max_party'))->numeric()->integer()->minValue(1)->maxValue(100)->required(),
                TextInput::make('min_notice_minutes')->label(PracticeLang::t('tables.admin.min_notice'))->numeric()->integer()->minValue(0)->required(),
                TextInput::make('max_advance_days')->label(PracticeLang::t('tables.admin.max_advance'))->numeric()->integer()->minValue(1)->maxValue(365)->required(),
                Toggle::make('combine_tables')->label(PracticeLang::t('tables.admin.combine')),
                TextInput::make('max_combined_tables')->label(PracticeLang::t('tables.admin.max_combined'))->numeric()->integer()->minValue(2)->maxValue(6)->required(),
                Toggle::make('auto_confirm')->label(PracticeLang::t('tables.admin.auto_confirm'))->helperText(PracticeLang::t('tables.admin.auto_confirm_help')),
                Toggle::make('waitlist_enabled')->label(PracticeLang::t('tables.admin.waitlist')),
                Toggle::make('guest_matching_enabled')->label(PracticeLang::t('tables.matching.setting'))->helperText(PracticeLang::t('tables.matching.setting_help'))->columnSpanFull(),
                Toggle::make('overbooking_enabled')->label(PracticeLang::t('tables.admin.overbooking'))->helperText(PracticeLang::t('tables.admin.overbooking_help')),
                TextInput::make('overbooking_percent')->label(PracticeLang::t('tables.admin.overbooking_percent'))->numeric()->integer()->minValue(0)->maxValue(50)->required(),
                TextInput::make('no_show_grace_minutes')->label(PracticeLang::t('tables.admin.grace'))->helperText(PracticeLang::t('tables.admin.grace_help'))->numeric()->integer()->minValue(0)->maxValue(120)->required(),
            ]),
            Section::make(PracticeLang::t('tables.admin.section_deposit'))->description(PracticeLang::t('tables.admin.deposit_help'))->columns(3)->schema([
                Toggle::make('deposit_enabled')->label(PracticeLang::t('tables.admin.deposit_enabled'))->columnSpanFull(),
                TextInput::make('deposit_per_person')->label(PracticeLang::t('tables.admin.deposit_per_person'))->numeric()->minValue(0),
                TextInput::make('deposit_min_party')->label(PracticeLang::t('tables.admin.deposit_min_party'))->numeric()->integer()->minValue(2)->maxValue(100)->required(),
            ]),
            Section::make(PracticeLang::t('tables.admin.section_areas'))->schema([
                Repeater::make('areas')->label(PracticeLang::t('tables.admin.areas'))->hiddenLabel()->columns(3)->defaultItems(0)->addActionLabel(PracticeLang::t('tables.admin.add_area'))->schema([
                    Hidden::make('id'),
                    TextInput::make('name')->label(PracticeLang::t('tables.admin.area_name'))->required()->maxLength(60),
                    TextInput::make('position')->label(PracticeLang::t('tables.admin.position'))->numeric()->integer()->default(0),
                    Toggle::make('active')->label(PracticeLang::t('tables.admin.active'))->default(true),
                ]),
            ]),
            Section::make(PracticeLang::t('tables.admin.section_tables'))->description(PracticeLang::t('tables.admin.tables_help'))->schema([
                Repeater::make('tables')->label(PracticeLang::t('tables.admin.tables'))->hiddenLabel()->columns(4)->defaultItems(0)->addActionLabel(PracticeLang::t('tables.admin.add_table'))->schema([
                    Hidden::make('id'),
                    TextInput::make('label')->label(PracticeLang::t('tables.admin.table_label'))->required()->maxLength(30),
                    Select::make('area_id')->label(PracticeLang::t('tables.admin.table_area'))->options($areas)->required(),
                    TextInput::make('capacity_min')->label(PracticeLang::t('tables.admin.capacity_min'))->numeric()->integer()->minValue(1)->maxValue(100)->required()->default(1),
                    TextInput::make('capacity_max')->label(PracticeLang::t('tables.admin.capacity_max'))->numeric()->integer()->minValue(1)->maxValue(100)->required()->default(2),
                    TextInput::make('grid_x')->label(PracticeLang::t('tables.layout.grid_x'))->numeric()->integer()->minValue(0)->maxValue(100),
                    TextInput::make('grid_y')->label(PracticeLang::t('tables.layout.grid_y'))->numeric()->integer()->minValue(0)->maxValue(100),
                    Toggle::make('combinable')->label(PracticeLang::t('tables.admin.combinable'))->default(true),
                    Toggle::make('active')->label(PracticeLang::t('tables.admin.active'))->default(true),
                    Select::make('adjacent')->label(PracticeLang::t('tables.admin.adjacent'))->helperText(PracticeLang::t('tables.admin.adjacent_help'))->multiple()->options($tables)->columnSpan(2),
                ]),
            ]),
            Section::make(PracticeLang::t('tables.admin.section_shifts'))->schema([
                Repeater::make('shifts')->label(PracticeLang::t('tables.admin.shifts'))->hiddenLabel()->columns(4)->defaultItems(0)->addActionLabel(PracticeLang::t('tables.admin.add_shift'))->schema([
                    Hidden::make('id'),
                    Select::make('weekday')->label(PracticeLang::t('tables.admin.weekday'))->options(array_map(fn (string $d): string => PracticeLang::t('tables.weekday.'.$d), $weekdays))->required(),
                    TextInput::make('name')->label(PracticeLang::t('tables.admin.shift_name'))->required()->maxLength(60),
                    TextInput::make('starts_at')->label(PracticeLang::t('tables.admin.starts_at'))->type('time')->required(),
                    TextInput::make('last_seating_at')->label(PracticeLang::t('tables.admin.last_seating'))->type('time')->required(),
                    TextInput::make('ends_at')->label(PracticeLang::t('tables.admin.ends_at'))->type('time')->required(),
                    TextInput::make('max_covers')->label(PracticeLang::t('tables.admin.max_covers'))->numeric()->integer()->minValue(1),
                    Toggle::make('active')->label(PracticeLang::t('tables.admin.active'))->default(true),
                ]),
            ]),
            Section::make(PracticeLang::t('tables.admin.section_dwell'))->description(PracticeLang::t('tables.admin.dwell_help'))->schema([
                Repeater::make('dwell')->label(PracticeLang::t('tables.admin.dwell'))->hiddenLabel()->columns(3)->defaultItems(0)->addActionLabel(PracticeLang::t('tables.admin.add_dwell'))->schema([
                    TextInput::make('party_min')->label(PracticeLang::t('tables.admin.party_min'))->numeric()->integer()->minValue(1)->maxValue(100)->required(),
                    TextInput::make('party_max')->label(PracticeLang::t('tables.admin.party_max'))->numeric()->integer()->minValue(1)->maxValue(100)->required(),
                    TextInput::make('duration_min')->label(PracticeLang::t('tables.admin.duration'))->numeric()->integer()->minValue(15)->maxValue(480)->required(),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);
        $location = $this->location();

        if (! $location instanceof Location) {
            return;
        }

        $state = $this->formSchema()->getState();

        try {
            app(TableSetupService::class)->save($location, $state, Auth::id() !== null ? (string) Auth::id() : null);
        } catch (TableRuleException) {
            Notification::make()->title(PracticeLang::t('tables.admin.save_invalid'))->danger()->send();

            return;
        }

        $this->loadLocation();
        Notification::make()->title(PracticeLang::t('tables.admin.saved'))->success()->send();
    }

    /**
     * Crtez sale: stolovi sa koordinatama (mreza 0-100) za prikaz i prevlacenje.
     *
     * @return list<array{id: string, label: string, area: string, capacity: int, x: int|null, y: int|null}>
     */
    public function layoutTables(): array
    {
        $areas = DiningArea::query()->where('location_id', $this->locationId)->pluck('name', 'id')->all();

        $out = [];

        foreach (DiningTable::query()->where('location_id', $this->locationId)->where('active', true)->orderBy('position')->naturalLabelOrder()->get() as $t) {
            $out[] = ['id' => $t->id, 'label' => $t->label, 'area' => is_string($areas[$t->area_id] ?? null) ? $areas[$t->area_id] : '', 'capacity' => $t->capacity_max, 'x' => $t->grid_x, 'y' => $t->grid_y];
        }

        return $out;
    }

    /** Poziva se iz crteza kad se sto spusti na novu poziciju; cuva odmah, bez cijelog obrasca. */
    public function placeTable(string $id, int|float|null $x, int|float|null $y): void
    {
        abort_unless(self::canAccess(), 403);
        $location = $this->location();

        if (! $location instanceof Location) {
            return;
        }

        app(TableSetupService::class)->place($location, [$id => [$x, $y]], Auth::id() !== null ? (string) Auth::id() : null);

        // Samo koordinate u obrascu; ostale nepospremljene izmjene ostaju.
        $tables = is_array($this->data['tables'] ?? null) ? $this->data['tables'] : [];

        foreach ($tables as $key => $row) {
            if (is_array($row) && ($row['id'] ?? null) === $id) {
                $row['grid_x'] = $x === null ? null : (int) round($x);
                $row['grid_y'] = $y === null ? null : (int) round($y);
                $tables[$key] = $row;
            }
        }

        $this->data['tables'] = $tables;
    }

    /**
     * @return array<string, string>
     */
    public function locations(): array
    {
        return PracticeOptions::locations();
    }
}
