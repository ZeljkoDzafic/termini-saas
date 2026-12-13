<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Scheduling\InvalidAppointmentTransitionException;
use App\Domain\Tables\GuestContact;
use App\Domain\Tables\Row;
use App\Domain\Tables\TableAvailability;
use App\Domain\Tables\TableConfig;
use App\Domain\Tables\TableFloorBoard;
use App\Domain\Tables\TableNotAvailableException;
use App\Domain\Tables\TableReservationService;
use App\Domain\Tables\TableRuleException;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\TableBookingScope;
use App\Models\Appointment;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\TableShift;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Pregled sale (spec 006): plan stolova po zonama sa statusom (slobodan / rezervisan / seated / zavrsen) za dan i smjenu, dnevna lista rezervacija,
 * kapacitet po smjeni, rucno dodavanje rezervacije i walk-in, premjestanje na drugi sto, dolazak / sjeo / zavrseno / no-show / otkaz.
 * Sve promjene idu kroz TableReservationService (zakljucavanje, EXCLUDE, audit); autorizacija je AppointmentPolicy.
 */
class TableFloor extends Page
{
    protected string $view = 'filament.practice.pages.table-floor';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?string $slug = 'sala';

    protected static ?int $navigationSort = 3;

    #[Url]
    public ?string $location = null;

    #[Url]
    public ?string $date = null;

    #[Url]
    public ?string $shift = null;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('tables.floor.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('tables.floor.title');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess() && TableBookingScope::enabled();
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Appointment::class);
    }

    public function mount(): void
    {
        $locations = TableBookingScope::locations();

        if ($this->location === null || ! array_key_exists($this->location, $locations)) {
            $this->location = array_key_first($locations);
        }

        $location = $this->ownLocation();

        if ($this->date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) !== 1) {
            $this->date = CarbonImmutable::now($location->timezone ?? Config::string('app.timezone'))->toDateString();
        }
    }

    public function arrive(string $id): void
    {
        $this->run($id, fn (Appointment $a) => app(TableReservationService::class)->arrive($a));
    }

    public function seat(string $id): void
    {
        $this->run($id, fn (Appointment $a) => app(TableReservationService::class)->seat($a));
    }

    public function complete(string $id): void
    {
        $this->run($id, fn (Appointment $a) => app(TableReservationService::class)->complete($a));
    }

    public function noShow(string $id): void
    {
        $this->run($id, fn (Appointment $a) => app(TableReservationService::class)->noShow($a));
    }

    public function cancelReservation(string $id): void
    {
        $this->run($id, fn (Appointment $a) => app(TableReservationService::class)->cancel($a, 'staff_request'));
    }

    public function confirmRequest(string $id): void
    {
        $this->run($id, fn (Appointment $a) => app(TableReservationService::class)->confirm($a));
    }

    /**
     * @param  \Closure(Appointment): mixed  $do
     */
    private function run(string $id, \Closure $do): void
    {
        $appointment = Appointment::query()->whereKey($id)->whereHas('tableReservation')->firstOrFail();
        Gate::authorize('update', $appointment);

        try {
            $do($appointment);
        } catch (InvalidAppointmentTransitionException|TableRuleException|\RuntimeException) {
            Notification::make()->title(PracticeLang::t('tables.floor.unchanged'))->danger()->send();
        }
    }

    public function moveAction(): Action
    {
        return Action::make('move')
            ->label(PracticeLang::t('tables.floor.move'))
            ->modalHeading(PracticeLang::t('tables.floor.move'))
            ->schema([
                Select::make('tables')->label(PracticeLang::t('tables.floor.move_to'))->multiple()->required()
                    ->options(fn (): array => DiningTable::query()->where('location_id', $this->location)->where('active', true)->naturalLabelOrder()->get()->mapWithKeys(fn (DiningTable $t): array => [$t->id => $t->label.' ('.$t->capacity_min.'-'.$t->capacity_max.')'])->all()),
            ])
            ->action(function (array $data, array $arguments): void {
                $appointment = Appointment::query()->whereKey(Row::str($arguments['appointment'] ?? ''))->whereHas('tableReservation')->firstOrFail();
                Gate::authorize('update', $appointment);
                $ids = array_values(array_filter(is_array($data['tables'] ?? null) ? $data['tables'] : [], 'is_string'));

                try {
                    app(TableReservationService::class)->moveToTables($appointment, $ids);
                    Notification::make()->title(PracticeLang::t('tables.floor.moved'))->success()->send();
                } catch (TableRuleException) {
                    Notification::make()->title(PracticeLang::t('tables.floor.move_failed'))->danger()->send();
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newReservation')
                ->label(PracticeLang::t('tables.floor.new_reservation'))
                ->icon('heroicon-o-plus')
                ->visible(fn (): bool => Auth::user()?->can('create', Appointment::class) === true)
                ->schema([
                    DatePicker::make('day')->label(PracticeLang::t('tables.manage.date'))->default(fn (): ?string => $this->date)->required()->live(),
                    TextInput::make('party')->label(PracticeLang::t('tables.floor.party'))->numeric()->integer()->minValue(1)->maxValue(100)->default(2)->required()->live(),
                    Select::make('slot')->label(PracticeLang::t('tables.floor.time'))->required()->options(fn (Get $get): array => $this->staffSlots(Row::str($get('day')), Row::int($get('party')))),
                    TextInput::make('name')->label(PracticeLang::t('tables.public.name'))->required()->maxLength(120),
                    TextInput::make('phone')->label(PracticeLang::t('tables.public.phone'))->tel()->maxLength(30),
                    TextInput::make('email')->label(PracticeLang::t('tables.public.email'))->email()->maxLength(160),
                    Select::make('occasion')->label(PracticeLang::t('tables.public.occasion'))->options(array_combine(TableConfig::OCCASIONS, array_map(fn (string $c): string => PracticeLang::t('tables.occasion.'.$c), TableConfig::OCCASIONS))),
                    Textarea::make('notes')->label(PracticeLang::t('tables.public.notes'))->maxLength(500),
                ])
                ->action(function (array $data): void {
                    Gate::authorize('create', Appointment::class);
                    $location = $this->ownLocation();

                    if (! $location instanceof Location) {
                        return;
                    }

                    try {
                        app(TableReservationService::class)->book(
                            $location,
                            CarbonImmutable::parse(Row::str($data['slot']))->utc(),
                            Row::int($data['party']),
                            new GuestContact(Row::str($data['name']), Row::str($data['phone'] ?? ''), Row::str($data['email'] ?? '') !== '' ? Row::str($data['email']) : null, app()->getLocale()),
                            'staff',
                            is_string($data['notes'] ?? null) ? $data['notes'] : null,
                            is_string($data['occasion'] ?? null) ? $data['occasion'] : null,
                        );
                        Notification::make()->title(PracticeLang::t('tables.floor.created'))->success()->send();
                    } catch (TableNotAvailableException|TableRuleException) {
                        Notification::make()->title(PracticeLang::t('tables.floor.no_table'))->danger()->send();
                    }
                }),
            Action::make('walkIn')
                ->label(PracticeLang::t('tables.floor.walk_in'))
                ->icon('heroicon-o-user-plus')
                ->color('gray')
                ->visible(fn (): bool => Auth::user()?->can('create', Appointment::class) === true)
                ->schema([
                    TextInput::make('party')->label(PracticeLang::t('tables.floor.party'))->numeric()->integer()->minValue(1)->maxValue(100)->default(2)->required(),
                    Select::make('tables')->label(PracticeLang::t('tables.floor.pick_tables'))->helperText(PracticeLang::t('tables.floor.pick_tables_help'))->multiple()
                        ->options(fn (): array => DiningTable::query()->where('location_id', $this->location)->where('active', true)->naturalLabelOrder()->get()->mapWithKeys(fn (DiningTable $t): array => [$t->id => $t->label.' ('.$t->capacity_min.'-'.$t->capacity_max.')'])->all()),
                    TextInput::make('name')->label(PracticeLang::t('tables.floor.walk_in_name'))->maxLength(120),
                ])
                ->action(function (array $data): void {
                    Gate::authorize('create', Appointment::class);
                    $location = $this->ownLocation();

                    if (! $location instanceof Location) {
                        return;
                    }

                    $picked = array_values(array_filter(is_array($data['tables'] ?? null) ? $data['tables'] : [], 'is_string'));
                    $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';

                    try {
                        app(TableReservationService::class)->walkIn($location, Row::int($data['party']), $name !== '' ? new GuestContact($name, '') : null, $picked !== [] ? $picked : null);
                        Notification::make()->title(PracticeLang::t('tables.floor.seated'))->success()->send();
                    } catch (TableNotAvailableException|TableRuleException) {
                        Notification::make()->title(PracticeLang::t('tables.floor.no_table'))->danger()->send();
                    }
                }),
        ];
    }

    /**
     * Termini za rucni unos osoblja: cijela mreza smjena (bez najave i horizonta), samo sa slobodnim stolom.
     *
     * @return array<string, string>
     */
    private function staffSlots(string $day, int $party): array
    {
        $location = $this->ownLocation();

        if (! $location instanceof Location || preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1 || $party < 1) {
            return [];
        }

        $out = [];

        foreach (app(TableAvailability::class)->slots($location, $day, $party, null, false) as $slot) {
            $out[$slot->start->toIso8601String()] = $slot->start->setTimezone($location->timezone)->format('H:i').($slot->overbooked ? ' *' : '');
        }

        return $out;
    }

    private function ownLocation(): ?Location
    {
        if ($this->location === null || ! array_key_exists($this->location, TableBookingScope::locations())) {
            return null;
        }

        $location = Location::query()->find($this->location);

        return $location instanceof Location ? $location : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $location = $this->ownLocation();
        $board = app(TableFloorBoard::class);
        $date = $this->date ?? CarbonImmutable::now()->toDateString();
        $shift = $this->shift;

        if ($location instanceof Location && $shift !== null && ! TableShift::query()->where('location_id', $location->id)->whereKey($shift)->exists()) {
            $shift = null;
        }

        return [
            'locations' => TableBookingScope::locations(),
            'plan' => $location instanceof Location ? $board->plan($location, $date, $shift) : null,
            'list' => $location instanceof Location ? $board->dayList($location, $date, $shift) : [],
            'capacity' => $location instanceof Location ? $board->shiftCapacity($location, $date) : [],
            'shifts' => $location instanceof Location ? TableShift::query()->where('location_id', $location->id)->where('weekday', CarbonImmutable::parse($date)->dayOfWeekIso)->where('active', true)->orderBy('starts_at')->pluck('name', 'id')->all() : [],
            'canUpdate' => Auth::user()?->can('create', Appointment::class) === true,
            'requested' => AppointmentStatus::Requested->value,
        ];
    }
}
