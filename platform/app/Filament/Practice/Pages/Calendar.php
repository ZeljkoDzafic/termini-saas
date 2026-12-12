<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Identity\OwnerAsDentistService;
use App\Domain\Scheduling\AppointmentCannotBeRescheduledException;
use App\Domain\Scheduling\RescheduleService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Support\AppointmentStatusPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Filament\Practice\Support\ProviderColor;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Provider;
use App\Models\ServicePhase;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Throwable;
use UnitEnum;

/**
 * Kalendar ordinacije (FR-005 "kalendar po lokaciji, stolici i pruzaocu").
 *
 * Dnevni prikaz: kolona po stomatologu (+ kolona "Nedodijeljeno" za zahtjeve bez pruzaoca).
 * Sedmicni prikaz: kolona po danu, svi (ili jedan izabrani) stomatolozi.
 *
 * Stranica je SAMO ZA CITANJE i navigaciju: klik na prazno polje vodi na "Novi termin" sa
 * popunjenim danom/vremenom/stomatologom, klik na termin vodi na njegov pregled gdje su akcije
 * (potvrda, dolazak, otkazivanje). Tako sva pravila booking-a ostaju na jednom mjestu
 * (BookingService i servisi u AppointmentsTable), a kalendar ne moze zaobici Ustav §5.
 *
 * Pristup: isti kao lista termina (AppointmentPolicy::viewAny). Ime pacijenta se dekriptuje samo
 * za termine koji su ionako vidljivi u listi; citanje Appointment modela auditira
 * SensitiveModelObserver.
 */
/**
 * @phpstan-type CalendarEvent array{id: string, column: string, top: float, height: float, startMin: int, endMin: int, time: string, patient: string, service: string, serviceColor: ?string, provider: ?string, status: string, class: string, tone: string, url: string, compact: bool, movable: bool, lane: int, lanes: int, passive: list<array{top: float, height: float}>}
 */
class Calendar extends Page
{
    public const int SLOT_MINUTES = 15;

    public const int HOUR_HEIGHT_PX = 72;

    protected string $view = 'filament.practice.pages.calendar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.calendar.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.calendar.nav');
    }

    protected static ?string $slug = 'kalendar';

    #[Url]
    public string $date = '';

    #[Url]
    public string $mode = 'day';

    #[Url]
    public ?string $location = null;

    #[Url]
    public ?string $provider = null;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Appointment::class);
    }

    public function mount(): void
    {
        if (! $this->isValidDate($this->date)) {
            $this->date = $this->today()->toDateString();
        }

        if (! in_array($this->mode, ['day', 'week', 'month'], true)) {
            $this->mode = 'day';
        }

        $locations = PracticeOptions::locations();

        if ($this->location === null || ! array_key_exists($this->location, $locations)) {
            $this->location = array_key_first($locations);
        }
    }

    public function updatedProvider(): void
    {
        $this->provider = $this->provider === '' ? null : $this->provider;
    }

    public function updatedLocation(): void
    {
        $this->provider = null;
    }

    public function previous(): void
    {
        $this->date = $this->current()->sub(match ($this->mode) {
            'week' => '1 week', 'month' => '1 month', default => '1 day'
        })->toDateString();
    }

    public function next(): void
    {
        $this->date = $this->current()->add(match ($this->mode) {
            'week' => '1 week', 'month' => '1 month', default => '1 day'
        })->toDateString();
    }

    public function goToday(): void
    {
        $this->date = $this->today()->toDateString();
    }

    public function setMode(string $mode): void
    {
        $this->mode = in_array($mode, ['day', 'week', 'month'], true) ? $mode : 'day';
    }

    /**
     * Prevlacenje termina (spec 002 PX-24, ADR-0019). Dnevni prikaz: kolona je stomatolog;
     * sedmicni: kolona je dan, stomatolog ostaje isti. Upis iskljucivo kroz RescheduleService.
     */
    public function moveAppointment(string $appointmentId, string $column, string $time): void
    {
        $appointment = Appointment::query()->find($appointmentId);
        $location = $this->location !== null ? Location::query()->find($this->location) : null;

        if (! $appointment instanceof Appointment || ! $location instanceof Location || preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time) !== 1) {
            return;
        }

        Gate::authorize('update', $appointment);

        $date = $this->mode === 'week' ? $column : $this->date;
        $provider = $this->mode === 'week' ? null : ($column === 'unassigned' ? '' : $column);

        if (! $this->isValidDate($date) || $provider === '') {
            Notification::make()->title(PracticeLang::t('practice.calendar.cannot_move'))->danger()->send();

            return;
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$time, $location->timezone);

        if (! $start instanceof CarbonImmutable) {
            return;
        }

        try {
            app(RescheduleService::class)->reschedule($appointment, $start->utc(), $provider);
        } catch (SlotNoLongerAvailableException) {
            Notification::make()->title(PracticeLang::t('practice.appointment.errors.slot_taken'))->danger()->send();

            return;
        } catch (AppointmentCannotBeRescheduledException) {
            Notification::make()->title(PracticeLang::t('practice.calendar.cannot_move'))->danger()->send();

            return;
        }

        Notification::make()
            ->title(PracticeLang::t('practice.calendar.moved', ['time' => $start->format('d.m. H:i')]))
            ->body(PracticeLang::t('practice.calendar.moved_body'))
            ->success()
            ->send();
    }

    private function myProviderId(): ?string
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null ? OwnerAsDentistService::providerFor($user, $org)?->id : null;
    }

    public function openDay(string $date): void
    {
        if ($this->isValidDate($date)) {
            $this->date = $date;
            $this->mode = 'day';
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label(PracticeLang::t('practice.print_schedule.action'))
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn (): string => PrintSchedule::getUrl(array_filter(['date' => $this->date, 'location' => $this->location])))
                ->openUrlInNewTab(),
            Action::make('list')
                ->label(PracticeLang::t('practice.appointment.actions.list'))
                ->icon('heroicon-o-list-bullet')
                ->color('gray')
                ->url(AppointmentResource::getUrl('index')),
            Action::make('create')
                ->label(PracticeLang::t('practice.appointment.actions.create'))
                ->icon('heroicon-o-plus')
                ->url(fn (): string => AppointmentResource::getUrl('create', array_filter([
                    'date' => $this->date,
                    'location' => $this->location,
                    'provider' => $this->provider,
                ])))
                ->visible(fn (): bool => Auth::user() instanceof User && Auth::user()->can('create', Appointment::class)),
        ];
    }

    /**
     * Sve sto view treba, izracunato jednom po renderu.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $location = $this->location !== null ? Location::query()->find($this->location) : null;
        $tz = $location instanceof Location ? $location->timezone : PracticeOptions::timezone();

        [$rangeStart, $days] = $this->range($tz);
        $appointments = $location instanceof Location ? $this->appointments($location, $rangeStart, $rangeStart->addDays(count($days))) : [];
        $columns = $this->columns($days, $appointments);
        [$startHour, $endHour] = $this->hourWindow($location, $days, $appointments, $tz);

        /** @var array<string, list<CalendarEvent>> $events */
        $events = [];

        foreach ($appointments as $appointment) {
            $event = $this->toEvent($appointment, $tz, $startHour);

            if ($event !== null) {
                $events[$event['column']][] = $event;
            }
        }

        foreach ($events as $column => $list) {
            $events[$column] = self::assignLanes($list);
        }

        $now = CarbonImmutable::now($tz);

        return [
            'locations' => PracticeOptions::locations(),
            'providers' => PracticeOptions::providers($this->location),
            'myProviderId' => $this->myProviderId(),
            'columns' => $columns,
            'events' => $events,
            'hours' => range($startHour, $endHour - 1),
            'startHour' => $startHour,
            'hourHeight' => self::HOUR_HEIGHT_PX,
            'slotMinutes' => self::SLOT_MINUTES,
            'heading' => $this->heading($days),
            'isToday' => $this->current()->isSameDay($this->today()),
            'nowColumn' => $this->mode === 'week' ? $now->toDateString() : null,
            'monthNumber' => $this->current()->month,
            'nowOffset' => $now->hour >= $startHour && $now->hour < $endHour && $this->containsToday($days, $now)
                ? (($now->hour - $startHour) * 60 + $now->minute) / 60 * self::HOUR_HEIGHT_PX
                : null,
            'summary' => $this->summary($appointments),
            'legend' => $this->legend(),
            'canCreate' => Auth::user() instanceof User && Auth::user()->can('create', Appointment::class),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: list<CarbonImmutable>}
     */
    private function range(string $tz): array
    {
        $current = CarbonImmutable::parse($this->current()->toDateString(), $tz)->startOfDay();
        // Mjesec: puna sedmica od ponedjeljka prije 1. do nedjelje poslije zadnjeg dana mjeseca.
        $start = match ($this->mode) {
            'week' => $current->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $current->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY),
            default => $current,
        };
        $count = match ($this->mode) {
            'week' => 7,
            'month' => (int) $start->diffInDays($current->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()) + 1,
            default => 1,
        };

        $days = [];

        for ($i = 0; $i < $count; $i++) {
            $days[] = $start->addDays($i);
        }

        return [$start, $days];
    }

    /**
     * @param  list<CarbonImmutable>  $days
     * @param  list<Appointment>  $appointments
     * @return list<array{key: string, label: string, sublabel: string, day?: string, date: string, provider: ?string, color?: ?string, today: bool}>
     */
    private function columns(array $days, array $appointments = []): array
    {
        $today = $this->today()->toDateString();

        if ($this->mode === 'week' || $this->mode === 'month') {
            return array_map(fn (CarbonImmutable $day): array => [
                'key' => $day->toDateString(),
                'label' => self::weekdayShort($day),
                'sublabel' => $day->format('d.m.'),
                'day' => $day->format('j'),
                'date' => $day->toDateString(),
                'provider' => $this->provider,
                'today' => $day->toDateString() === $today,
            ], $days);
        }

        $date = $days[0]->toDateString();
        $providers = PracticeOptions::providerModels($this->location);

        // Stomatolog ciji je angazman istekao ili mu je zakazivanje iskljuceno i dalje ima svoje
        // termine u ovom danu: bez kolone bi oni nestali iz prikaza (nalaz Codex review-a na PR #6).
        $known = array_map(fn (Provider $p): string => (string) $p->id, $providers);
        $missing = array_values(array_diff(
            array_unique(array_filter(array_map(fn (Appointment $a): ?string => $a->provider_id, $appointments))),
            $known,
        ));

        if ($missing !== []) {
            $providers = [...$providers, ...Provider::query()->whereIn('id', $missing)->orderBy('display_name')->get()->all()];
        }

        if ($this->provider !== null) {
            $providers = array_values(array_filter($providers, fn (Provider $p): bool => $p->id === $this->provider));
        }

        $columns = array_map(fn (Provider $provider): array => [
            'key' => $provider->id,
            'label' => $provider->display_name,
            'sublabel' => PracticeLang::t('practice.common.dentist'),
            'date' => $date,
            'provider' => $provider->id,
            'color' => ProviderColor::for($provider->id),
            'today' => $date === $today,
        ], $providers);

        $columns[] = [
            'key' => 'unassigned',
            'label' => PracticeLang::t('practice.calendar.unassigned'),
            'sublabel' => PracticeLang::t('practice.calendar.unassigned_sub'),
            'date' => $date,
            'provider' => null,
            'today' => $date === $today,
        ];

        return $columns;
    }

    /**
     * @return list<Appointment>
     */
    private function appointments(Location $location, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Appointment::query()
            ->with(['patientIdentity', 'service.phases', 'provider'])
            ->where('location_id', $location->id)
            ->whereIn('status', AppointmentStatusPresenter::occupyingValues())
            ->when($this->provider !== null, fn ($query) => $query->where('provider_id', $this->provider))
            ->whereRaw('slot && tstzrange(?, ?)', [$from->utc(), $to->utc()])
            ->orderByRaw('lower(slot)')
            ->get()
            ->all());
    }

    /**
     * Prozor sati: radno vrijeme lokacije za prikazane dane, prosireno da obuhvati svaki termin
     * (termin van radnog vremena se nikad ne smije "izgubiti" iz prikaza).
     *
     * @param  list<CarbonImmutable>  $days
     * @param  list<Appointment>  $appointments
     * @return array{0: int, 1: int}
     */
    private function hourWindow(?Location $location, array $days, array $appointments, string $tz): array
    {
        $start = 24;
        $end = 0;

        if ($location instanceof Location) {
            $weekdays = array_unique(array_map(fn (CarbonImmutable $d): int => $d->dayOfWeek, $days));
            $hours = LocationOpeningHour::query()
                ->where('location_id', $location->id)
                ->whereIn('weekday', $weekdays)
                ->get(['opens_at', 'closes_at']);

            foreach ($hours as $row) {
                $opens = (int) substr((string) $row->opens_at, 0, 2);
                $closes = (int) ceil(((int) substr((string) $row->closes_at, 0, 2) * 60 + (int) substr((string) $row->closes_at, 3, 2)) / 60);
                $start = min($start, $opens);
                $end = max($end, $closes);
            }
        }

        foreach ($appointments as $appointment) {
            $s = $appointment->slot->start?->setTimezone($tz);
            $e = $appointment->slot->end?->setTimezone($tz);

            if ($s !== null) {
                $start = min($start, $s->hour);
            }

            if ($e !== null) {
                $end = max($end, $e->minute > 0 ? $e->hour + 1 : max($e->hour, 1));
            }
        }

        if ($start >= $end) {
            return [8, 20];
        }

        return [max(0, $start), min(24, max($end, $start + 1))];
    }

    /**
     * @return CalendarEvent|null
     */
    private function toEvent(Appointment $appointment, string $tz, int $startHour): ?array
    {
        $start = $appointment->slot->start?->setTimezone($tz);
        $end = $appointment->slot->end?->setTimezone($tz);

        if ($start === null || $end === null) {
            return null;
        }

        $column = $this->mode !== 'day'
            ? $start->toDateString()
            : ($appointment->provider_id ?? 'unassigned');

        $minutesFromTop = ($start->hour - $startHour) * 60 + $start->minute;
        $duration = max(15, (int) $start->diffInMinutes($end));

        return [
            'id' => (string) $appointment->id,
            'column' => (string) $column,
            'top' => $minutesFromTop / 60 * self::HOUR_HEIGHT_PX,
            'height' => (float) max(20, $duration / 60 * self::HOUR_HEIGHT_PX - 2),
            'startMin' => $start->hour * 60 + $start->minute,
            'endMin' => $start->hour * 60 + $start->minute + $duration,
            'time' => $start->format('H:i').' – '.$end->format('H:i'),
            'patient' => PracticeOptions::patientLabel($appointment->patientIdentity),
            'service' => $appointment->service->name ?? PracticeLang::t('practice.appointment.fields.service_missing'),
            'serviceColor' => $appointment->service?->color,
            'provider' => $appointment->provider->display_name ?? null,
            'color' => ProviderColor::for($appointment->provider_id),
            'status' => AppointmentStatusPresenter::label($appointment->status),
            'class' => AppointmentStatusPresenter::calendarClass($appointment->status),
            'tone' => AppointmentStatusPresenter::tone($appointment->status),
            'url' => AppointmentResource::getUrl('view', ['record' => $appointment->id]),
            'compact' => $duration < 25,
            'movable' => $appointment->status === AppointmentStatus::Confirmed && $start->isFuture()
                && Auth::user() instanceof User && Auth::user()->can('update', $appointment),
            'lane' => 0,
            'lanes' => 1,
            'passive' => $this->passiveSegments($appointment),
        ];
    }

    /**
     * Pasivne faze usluge (ADR T-0001 korak 3: osoblje je slobodno, resurs zauzet) kao procenti visine termina,
     * za sjencenje u kalendaru. Termin je i dalje jedan blok; usluga bez faza vraca praznu listu.
     *
     * @return list<array{top: float, height: float}>
     */
    private function passiveSegments(Appointment $appointment): array
    {
        $phases = $appointment->service?->phases;

        if ($phases === null || $phases->isEmpty()) {
            return [];
        }

        $total = 0;

        foreach ($phases as $phase) {
            $total += $phase->duration_min;
        }

        if ($total <= 0) {
            return [];
        }

        $segments = [];
        $offset = 0;

        foreach ($phases as $phase) {
            if ($phase->kind === ServicePhase::PASSIVE) {
                $segments[] = ['top' => round($offset / $total * 100, 2), 'height' => round($phase->duration_min / $total * 100, 2)];
            }

            $offset += $phase->duration_min;
        }

        return $segments;
    }

    /**
     * Termini koji se preklapaju u istoj koloni dijele sirinu (npr. dva zahtjeva bez stomatologa
     * u isto vrijeme, ili dva stomatologa u sedmicnom prikazu). Pohlepno: termin ide u prvu
     * traku koja je slobodna u njegovom pocetku; svi termini jednog preklopljenog grozda dijele
     * isti broj traka.
     *
     * @param  list<CalendarEvent>  $events
     * @return list<CalendarEvent>
     */
    public static function assignLanes(array $events): array
    {
        usort($events, fn (array $a, array $b): int => [$a['startMin'], $a['endMin']] <=> [$b['startMin'], $b['endMin']]);

        /** @var list<int> $clusterOf */
        $clusterOf = [];
        /** @var array<int, int> $lanesInCluster */
        $lanesInCluster = [];
        $cluster = -1;
        $clusterEnd = -1;
        $laneEnds = [];

        foreach ($events as $i => $event) {
            if ($cluster === -1 || $event['startMin'] >= $clusterEnd) {
                $cluster++;
                $laneEnds = [];
                $clusterEnd = $event['endMin'];
            }

            $lane = 0;

            while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $event['startMin']) {
                $lane++;
            }

            $laneEnds[$lane] = $event['endMin'];
            $events[$i]['lane'] = $lane;
            $clusterOf[$i] = $cluster;
            $lanesInCluster[$cluster] = max($lanesInCluster[$cluster] ?? 1, $lane + 1);
            $clusterEnd = max($clusterEnd, $event['endMin']);
        }

        foreach ($events as $i => $event) {
            $events[$i]['lanes'] = $lanesInCluster[$clusterOf[$i]] ?? 1;
        }

        return $events;
    }

    /**
     * @param  list<Appointment>  $appointments
     * @return array{total: int, requested: int, confirmed: int, arrived: int, done: int}
     */
    private function summary(array $appointments): array
    {
        $summary = ['total' => count($appointments), 'requested' => 0, 'confirmed' => 0, 'arrived' => 0, 'done' => 0];

        foreach ($appointments as $appointment) {
            match ($appointment->status->value) {
                'requested', 'held' => $summary['requested']++,
                'confirmed' => $summary['confirmed']++,
                'checked_in', 'in_progress' => $summary['arrived']++,
                'completed' => $summary['done']++,
                default => null,
            };
        }

        return $summary;
    }

    /**
     * @return list<array{label: string, tone: string}>
     */
    private function legend(): array
    {
        $legend = [];

        foreach (AppointmentStatusPresenter::occupyingValues() as $value) {
            $status = AppointmentStatus::from($value);

            if ($status === AppointmentStatus::Held) {
                continue;
            }

            $legend[] = ['label' => AppointmentStatusPresenter::label($status), 'tone' => AppointmentStatusPresenter::tone($status)];
        }

        return $legend;
    }

    /**
     * @param  list<CarbonImmutable>  $days
     */
    private function heading(array $days): string
    {
        $first = $days[0];

        if ($this->mode === 'day') {
            return self::weekdayLong($first).', '.$first->format('d.m.Y');
        }

        if ($this->mode === 'month') {
            $locale = match (app()->getLocale()) {
                'sr' => 'sr_Latn',
                'sr-Cyrl' => 'sr_Cyrl',
                default => app()->getLocale(),
            };
            $localized = $this->current()->locale($locale);

            return $localized instanceof CarbonImmutable ? mb_convert_case($localized->translatedFormat('F Y'), MB_CASE_TITLE) : $this->current()->format('m.Y');
        }

        $last = $days[count($days) - 1];

        return $first->format('d.m.').' – '.$last->format('d.m.Y');
    }

    /**
     * @param  list<CarbonImmutable>  $days
     */
    private function containsToday(array $days, CarbonImmutable $now): bool
    {
        foreach ($days as $day) {
            if ($day->isSameDay($now)) {
                return true;
            }
        }

        return false;
    }

    private function current(): CarbonImmutable
    {
        return $this->isValidDate($this->date)
            ? CarbonImmutable::parse($this->date, PracticeOptions::timezone())->startOfDay()
            : $this->today();
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(PracticeOptions::timezone())->startOfDay();
    }

    private function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        try {
            CarbonImmutable::parse($value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function weekdayShort(CarbonImmutable $day): string
    {
        return PracticeLang::t('practice.common.weekday_short.'.self::dayKey($day));
    }

    public static function weekdayLong(CarbonImmutable $day): string
    {
        return PracticeLang::t('practice.common.weekday.'.self::dayKey($day));
    }

    private static function dayKey(CarbonImmutable $day): string
    {
        return ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'][$day->dayOfWeek];
    }
}
