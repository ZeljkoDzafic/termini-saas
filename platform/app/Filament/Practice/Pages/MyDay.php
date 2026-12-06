<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Identity\OwnerAsDentistService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\InvalidAppointmentTransitionException;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Support\AppointmentStatusPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\OrganizationPatientRecord;
use App\Models\Provider;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * "Moj dan" (vlasnik koji je i stomatolog, ili stomatolog): moji danasnji pacijenti po redu,
 * sljedeci pacijent sa upozorenjima i brze akcije. Vlasnik bez profila stomatologa ovdje
 * jednim klikom pocinje raditi i kao stomatolog (OwnerAsDentistService).
 */
class MyDay extends Page
{
    protected string $view = 'filament.practice.pages.my-day';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'moj-dan';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.my_day.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.my_day.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Appointment::class);
    }

    public static function shouldRegisterNavigation(): bool
    {
        // U meniju samo za one koji rade kao stomatolog ili mogu postati (vlasnik).
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null
            && (OwnerAsDentistService::providerFor($user, $org) instanceof Provider || $user->can('create', Location::class));
    }

    public function advance(string $appointmentId, string $to): void
    {
        $appointment = Appointment::query()->findOrFail($appointmentId);
        Gate::authorize('update', $appointment);
        $lifecycle = app(AppointmentLifecycleService::class);

        try {
            match ($to) {
                'checked_in' => $lifecycle->checkIn($appointment),
                'in_progress' => $lifecycle->start($appointment),
                'completed' => $lifecycle->complete($appointment),
                default => null,
            };
        } catch (InvalidAppointmentTransitionException) {
            Notification::make()->title(PracticeLang::t('practice.appointment.notifications.status_unchanged'))->danger()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('becomeDentist')
                ->label(PracticeLang::t('practice.my_day.become'))
                ->icon('heroicon-o-user-plus')
                ->visible(fn (): bool => $this->provider() === null && Auth::user() instanceof User && Auth::user()->can('create', Location::class))
                ->modalHeading(PracticeLang::t('practice.my_day.become'))
                ->modalDescription(PracticeLang::t('practice.my_day.become_hint'))
                ->schema([
                    TextInput::make('display_name')->label(PracticeLang::t('practice.my_day.display_name'))->required()->maxLength(120),
                    TextInput::make('title')->label(PracticeLang::t('practice.ui.zvanje'))->maxLength(120),
                    Select::make('location')->label(PracticeLang::t('practice.ui.lokacija'))->options(fn (): array => PracticeOptions::locations())->default(fn (): ?string => PracticeOptions::defaultLocationId())->required(),
                ])
                ->action(function (array $data): void {
                    $user = Auth::user();
                    $location = Location::query()->find(is_string($data['location'] ?? null) ? $data['location'] : null);

                    if (! $user instanceof User || ! $location instanceof Location || ! $user->can('create', Location::class)) {
                        return;
                    }

                    app(OwnerAsDentistService::class)->enable($user, $location, is_string($data['display_name'] ?? null) ? $data['display_name'] : '', is_string($data['title'] ?? null) ? $data['title'] : null);
                    Notification::make()->title(PracticeLang::t('practice.my_day.became'))->success()->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $provider = $this->provider();
        $tz = PracticeOptions::timezone();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $items = [];

        if ($provider instanceof Provider) {
            $appointments = Appointment::query()
                ->with(['service', 'location', 'patientIdentity'])
                ->where('provider_id', $provider->id)
                ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::Requested->value])
                ->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$today->utc(), $today->addDay()->utc()])
                ->orderByRaw('lower(slot)')
                ->get();

            foreach ($appointments as $appointment) {
                $record = $appointment->patient_identity_id !== null
                    ? OrganizationPatientRecord::query()->where('patient_identity_id', $appointment->patient_identity_id)->first()
                    : null;
                $alerts = $record instanceof OrganizationPatientRecord ? array_values(array_filter(array_map(
                    fn (mixed $a): ?string => is_array($a) && is_string($a['text'] ?? null) ? $a['text'] : null,
                    $record->alerts_summary,
                ))) : [];

                if ($record instanceof OrganizationPatientRecord && $record->anamnesisStale()) {
                    $alerts[] = PracticeLang::t('practice.anamnesis.stale_short');
                }

                $items[] = [
                    'id' => (string) $appointment->id,
                    'time' => $appointment->slot->start?->setTimezone($tz)->format('H:i') ?? '',
                    'end' => $appointment->slot->end?->setTimezone($tz)->format('H:i') ?? '',
                    'patient' => PracticeOptions::patientLabel($appointment->patientIdentity),
                    'service' => $appointment->service->name ?? '',
                    'status' => $appointment->status->value,
                    'status_label' => AppointmentStatusPresenter::label($appointment->status),
                    'tone' => AppointmentStatusPresenter::tone($appointment->status),
                    'alerts' => $alerts,
                    'record_url' => $record instanceof OrganizationPatientRecord ? OrganizationPatientRecordResource::getUrl('view', ['record' => $record]) : null,
                ];
            }
        }

        $next = collect($items)->first(fn (array $i): bool => in_array($i['status'], ['in_progress', 'checked_in', 'confirmed'], true));

        return [
            'provider' => $provider,
            'items' => $items,
            'next' => $next,
            'counts' => [
                'total' => count($items),
                'done' => count(array_filter($items, fn (array $i): bool => $i['status'] === 'completed')),
                'waiting' => count(array_filter($items, fn (array $i): bool => $i['status'] === 'checked_in')),
            ],
            'calendarUrl' => $provider instanceof Provider ? Calendar::getUrl(['provider' => $provider->id]) : null,
        ];
    }

    private function provider(): ?Provider
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null ? OwnerAsDentistService::providerFor($user, $org) : null;
    }
}
