<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments\Tables;

use App\Domain\Scheduling\AppointmentCannotBeRescheduledException;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\AppointmentSeriesService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\IndirectBookingService;
use App\Domain\Scheduling\InvalidAppointmentTransitionException;
use App\Domain\Scheduling\InvalidLicenseForBookingException;
use App\Domain\Scheduling\NoShowService;
use App\Domain\Scheduling\PostVisitService;
use App\Domain\Scheduling\RescheduleService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Pages\Calendar;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentBookingFields;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentInfolist;
use App\Filament\Practice\Resources\Invoices\Tables\InvoiceActions;
use App\Filament\Practice\Support\AppointmentStatusPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\Location;
use App\Models\Review;
use App\Models\Service;
use App\Models\WaitlistEntry;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Lista termina ordinacije sa akcijama prijema.
 *
 * Svaka akcija koja mijenja termin ide kroz domenski servis, nikad `$record->update()`:
 *  - potvrda/odbijanje zahtjeva: IndirectBookingService (rezervacija resursa, Ustav §5);
 *  - otkazivanje: CancellationService (oslobadja resurse, nudi slot listi cekanja);
 *  - nije dosao: NoShowService;
 *  - stigao / u toku / zavrsen: AppointmentLifecycleService (audit prelaza).
 *
 * Akcije su javne static metode jer ih koriste i Pages\ViewAppointment i kalendar.
 */
final class AppointmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['patientIdentity', 'provider', 'service', 'location'])
                ->orderByRaw('lower(slot) asc'))
            ->columns([
                TextColumn::make('when')
                    ->label(PracticeLang::t('practice.appointment.fields.when'))
                    ->getStateUsing(fn (Appointment $record): string => AppointmentInfolist::when($record))
                    ->description(fn (Appointment $record): string => self::relativeDay($record))
                    ->weight('medium'),
                TextColumn::make('patient')
                    ->label(PracticeLang::t('practice.appointment.fields.patient'))
                    ->getStateUsing(fn (Appointment $record): string => PracticeOptions::patientLabel($record->patientIdentity))
                    ->icon('heroicon-o-user'),
                TextColumn::make('service.name')
                    ->label(PracticeLang::t('practice.appointment.fields.service'))
                    ->placeholder('—'),
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.appointment.fields.provider'))
                    ->placeholder(PracticeLang::t('practice.common.unassigned')),
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('practice.appointment.fields.location'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.appointment.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (AppointmentStatus $state): string => AppointmentStatusPresenter::label($state))
                    ->color(fn (AppointmentStatus $state): string => AppointmentStatusPresenter::color($state))
                    // Spec 002 PX-14: pacijent potvrdio dolazak linkom iz podsjetnika.
                    ->description(fn (Appointment $record): ?string => $record->patient_confirmed_at !== null && $record->status === AppointmentStatus::Confirmed
                        ? '✓ '.PracticeLang::t('practice.appointment.fields.patient_confirmed')
                        : null),
                TextColumn::make('source')
                    ->label(PracticeLang::t('practice.appointment.fields.source'))
                    ->formatStateUsing(fn (string $state): string => AppointmentInfolist::sourceLabel($state))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(PracticeLang::t('practice.appointment.fields.status'))
                    ->multiple()
                    ->options(AppointmentStatusPresenter::options()),
                SelectFilter::make('provider_id')
                    ->label(PracticeLang::t('practice.appointment.fields.provider'))
                    ->options(fn (): array => PracticeOptions::providers()),
                SelectFilter::make('location_id')
                    ->label(PracticeLang::t('practice.appointment.fields.location'))
                    ->options(fn (): array => PracticeOptions::locations()),
                Filter::make('period')
                    ->label(PracticeLang::t('practice.appointment.fields.period'))
                    ->schema([
                        DatePicker::make('from')->label(PracticeLang::t('practice.appointment.fields.from'))->native(false)->displayFormat('d.m.Y'),
                        DatePicker::make('until')->label(PracticeLang::t('practice.appointment.fields.until'))->native(false)->displayFormat('d.m.Y'),
                    ])
                    ->columns(2)
                    ->query(function (Builder $query, array $data): Builder {
                        $tz = PracticeOptions::timezone();

                        if (is_string($data['from'] ?? null) && $data['from'] !== '') {
                            $query->whereRaw('lower(slot) >= ?', [CarbonImmutable::parse($data['from'], $tz)->startOfDay()->utc()]);
                        }

                        if (is_string($data['until'] ?? null) && $data['until'] !== '') {
                            $query->whereRaw('lower(slot) < ?', [CarbonImmutable::parse($data['until'], $tz)->addDay()->startOfDay()->utc()]);
                        }

                        return $query;
                    }),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                ...self::workflowActions(),
                ActionGroup::make([
                    self::rescheduleAction(),
                    InvoiceActions::createFromAppointment(),
                    self::noShowAction(),
                    self::requestReviewAction(),
                    self::rejectAction(),
                    self::cancelAction(),
                ]),
            ])
            ->emptyStateHeading(PracticeLang::t('practice.appointment.empty_heading'))
            ->emptyStateDescription(PracticeLang::t('practice.appointment.empty_description'))
            ->emptyStateIcon('heroicon-o-calendar')
            ->poll('60s');
    }

    /**
     * Glavne akcije tekuceg koraka (vidljiva je samo ona koja ima smisla za status).
     *
     * @return list<Action>
     */
    public static function workflowActions(): array
    {
        return [
            self::confirmRequestAction(),
            self::lifecycleAction('checkIn', PracticeLang::t('practice.appointment.actions.check_in'), 'heroicon-o-arrow-right-end-on-rectangle', 'info', AppointmentStatus::CheckedIn),
            self::lifecycleAction('start', PracticeLang::t('practice.appointment.actions.start'), 'heroicon-o-play', 'success', AppointmentStatus::InProgress),
            self::lifecycleAction('complete', PracticeLang::t('practice.appointment.actions.complete'), 'heroicon-o-check-badge', 'gray', AppointmentStatus::Completed),
        ];
    }

    /**
     * @return list<Action>
     */
    public static function secondaryActions(): array
    {
        return [self::rescheduleAction(), InvoiceActions::createFromAppointment(), self::noShowAction(), self::rejectAction(), self::cancelAction(), self::moveSeriesAction(), self::cancelSeriesAction()];
    }

    public static function confirmRequestAction(): Action
    {
        return Action::make('confirmRequest')
            ->label(PracticeLang::t('practice.appointment.actions.confirm_request'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Requested)
            ->authorize('update')
            ->modalHeading(PracticeLang::t('practice.appointment.modals.confirm_heading'))
            ->modalDescription(PracticeLang::t('practice.appointment.modals.confirm_description'))
            ->modalSubmitActionLabel(PracticeLang::t('practice.appointment.actions.confirm_submit'))
            ->fillForm(fn (Appointment $record): array => [
                'location_id' => $record->location_id,
                'service_id' => $record->service_id,
                'provider_id' => $record->provider_id,
                'date' => $record->slot->start?->setTimezone(PracticeOptions::timezone())->toDateString(),
            ])
            ->schema(AppointmentBookingFields::make(withPrefill: false, lockLocation: true))
            ->action(function (Appointment $record, array $data): void {
                $slot = AppointmentBookingFields::decodeSlot($data['slot'] ?? null);
                // Uvijek lokacija ZAHTJEVA, nikad vrijednost iz forme (vidi lockLocation).
                $location = Location::query()->find($record->location_id);
                $service = Service::query()->find($data['service_id'] ?? null);

                if ($slot === null || ! $location instanceof Location || ! $service instanceof Service) {
                    self::fail(PracticeLang::t('practice.appointment.notifications.not_confirmed'), PracticeLang::t('practice.appointment.errors.incomplete_confirm'));
                }

                $engagement = PracticeOptions::engagementFor($slot['providerId'], (string) $location->id);

                if ($engagement === null) {
                    self::fail(PracticeLang::t('practice.appointment.notifications.not_confirmed'), PracticeLang::t('practice.appointment.errors.no_engagement'));
                }

                try {
                    app(IndirectBookingService::class)->confirm(
                        $record,
                        $service,
                        $location,
                        $engagement,
                        $slot['start'],
                        $slot['start']->addMinutes($service->duration_min),
                    );
                } catch (SlotNoLongerAvailableException|InvalidLicenseForBookingException|RuntimeException $e) {
                    self::fail(PracticeLang::t('practice.appointment.notifications.not_confirmed'), self::friendly($e));
                }

                Notification::make()->title(PracticeLang::t('practice.appointment.notifications.confirmed'))->success()->send();
            });
    }

    /**
     * Premjestanje potvrdjenog termina bez misa (isti servis kao prevlacenje u kalendaru,
     * ADR-0019): lokacija i usluga su zakljucane, bira se novi slobodan termin i stomatolog.
     */
    public static function rescheduleAction(): Action
    {
        return Action::make('reschedule')
            ->label(PracticeLang::t('practice.appointment.actions.reschedule'))
            ->icon('heroicon-o-arrows-right-left')
            ->color('gray')
            ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Confirmed && (bool) $record->slot->start?->isFuture())
            ->authorize('update')
            ->modalHeading(PracticeLang::t('practice.appointment.actions.reschedule'))
            ->modalSubmitActionLabel(PracticeLang::t('practice.appointment.actions.reschedule'))
            ->fillForm(fn (Appointment $record): array => [
                'location_id' => $record->location_id,
                'service_id' => $record->service_id,
                'provider_id' => $record->provider_id,
                'date' => $record->slot->start?->setTimezone(PracticeOptions::timezone())->toDateString(),
            ])
            ->schema(AppointmentBookingFields::make(withPrefill: false, lockLocation: true, lockService: true))
            ->action(function (Appointment $record, array $data): void {
                $slot = AppointmentBookingFields::decodeSlot($data['slot'] ?? null);

                if ($slot === null) {
                    self::fail(PracticeLang::t('practice.calendar.cannot_move'));
                }

                try {
                    app(RescheduleService::class)->reschedule($record, $slot['start'], $slot['providerId']);
                } catch (SlotNoLongerAvailableException) {
                    self::fail(PracticeLang::t('practice.appointment.errors.slot_taken'));
                } catch (AppointmentCannotBeRescheduledException) {
                    self::fail(PracticeLang::t('practice.calendar.cannot_move'));
                }

                Notification::make()
                    ->title(PracticeLang::t('practice.calendar.moved', ['time' => $slot['start']->setTimezone(PracticeOptions::timezone())->format('d.m. H:i')]))
                    ->body(PracticeLang::t('practice.calendar.moved_body'))
                    ->success()
                    ->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(PracticeLang::t('practice.appointment.actions.reject'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Requested)
            ->authorize('update')
            ->requiresConfirmation()
            ->modalDescription(PracticeLang::t('practice.appointment.modals.reject_description'))
            ->action(function (Appointment $record): void {
                try {
                    app(IndirectBookingService::class)->reject($record);
                } catch (RuntimeException $e) {
                    self::fail(PracticeLang::t('practice.appointment.notifications.not_rejected'), PracticeLang::t('practice.appointment.errors.invalid_state'));
                }

                Notification::make()->title(PracticeLang::t('practice.appointment.notifications.rejected'))->success()->send();
            });
    }

    public static function lifecycleAction(string $name, string $label, string $icon, string $color, AppointmentStatus $to): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->button()
            ->size('sm')
            ->visible(fn (Appointment $record): bool => AppointmentLifecycleService::canTransition($record, $to))
            ->authorize('update')
            ->action(function (Appointment $record) use ($to): void {
                $service = app(AppointmentLifecycleService::class);

                try {
                    match ($to) {
                        AppointmentStatus::CheckedIn => $service->checkIn($record),
                        AppointmentStatus::InProgress => $service->start($record),
                        default => $service->complete($record),
                    };
                } catch (InvalidAppointmentTransitionException $e) {
                    self::fail(PracticeLang::t('practice.appointment.notifications.status_unchanged'), PracticeLang::t('practice.appointment.errors.invalid_state'));
                }

                Notification::make()
                    ->title(AppointmentStatusPresenter::label($to))
                    ->success()
                    ->send();
            });
    }

    /**
     * Rucni zahtjev za recenziju zavrsene posjete (inace ide automatski 2-48 h poslije posjete):
     * poruka sa potpisanim linkom kroz kanale koje je klijent odobrio, jednom po terminu.
     */
    public static function requestReviewAction(): Action
    {
        return Action::make('requestReview')
            ->label(PracticeLang::t('growth.reviews.request'))
            ->icon('heroicon-o-star')
            ->authorize('update')
            ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Completed
                && $record->patient_identity_id !== null
                && ! Review::query()->where('appointment_id', $record->id)->exists())
            ->action(function (Appointment $record): void {
                $sent = app(PostVisitService::class)->send($record);
                $notification = Notification::make()->title(PracticeLang::t($sent ? 'growth.reviews.request_sent' : 'growth.reviews.request_failed'));
                ($sent ? $notification->success() : $notification->warning())->send();
            });
    }

    public static function noShowAction(): Action
    {
        return Action::make('noShow')
            ->label(PracticeLang::t('practice.appointment.actions.no_show'))
            ->icon('heroicon-o-user-minus')
            ->color('warning')
            ->visible(fn (Appointment $record): bool => in_array($record->status, [AppointmentStatus::Confirmed, AppointmentStatus::CheckedIn], true))
            ->authorize('update')
            ->requiresConfirmation()
            ->modalDescription(PracticeLang::t('practice.appointment.modals.no_show_description'))
            ->action(function (Appointment $record): void {
                try {
                    $offered = app(NoShowService::class)->markNoShow($record);
                } catch (RuntimeException $e) {
                    self::fail(PracticeLang::t('practice.appointment.notifications.status_unchanged'), PracticeLang::t('practice.appointment.errors.invalid_state'));
                }

                self::notifyWaitlist(PracticeLang::t('practice.appointment.notifications.no_show'), $offered);
            });
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label(PracticeLang::t('practice.appointment.actions.cancel'))
            ->icon('heroicon-o-calendar-days')
            ->color('danger')
            ->visible(fn (Appointment $record): bool => in_array($record->status, [AppointmentStatus::Confirmed, AppointmentStatus::Held, AppointmentStatus::CheckedIn], true))
            ->authorize('update')
            ->modalHeading(PracticeLang::t('practice.appointment.modals.cancel_heading'))
            ->modalSubmitActionLabel(PracticeLang::t('practice.appointment.actions.cancel'))
            ->schema([
                Select::make('reason')
                    ->label(PracticeLang::t('practice.appointment.fields.reason'))
                    ->options([
                        'patient_request' => PracticeLang::t('practice.appointment.reasons.patient_request'),
                        'provider_unavailable' => PracticeLang::t('practice.appointment.reasons.provider_unavailable'),
                        'practice_closure' => PracticeLang::t('practice.appointment.reasons.practice_closure'),
                        'rescheduled' => PracticeLang::t('practice.appointment.reasons.rescheduled'),
                        'other' => PracticeLang::t('practice.appointment.reasons.other'),
                    ])
                    ->default('patient_request')
                    ->required(),
                Toggle::make('offer_to_waitlist')
                    ->label(PracticeLang::t('practice.appointment.fields.offer_waitlist'))
                    ->default(true),
            ])
            ->action(function (Appointment $record, array $data): void {
                $reason = is_string($data['reason'] ?? null) ? $data['reason'] : 'patient_request';
                $offered = app(CancellationService::class)->cancel($record, $reason, (bool) ($data['offer_to_waitlist'] ?? true));

                self::notifyWaitlist(PracticeLang::t('practice.appointment.notifications.cancelled'), $offered);
            });
    }

    /** Premjesta ovaj i sve kasnije potvrdjene termine iste serije za isti pomak (sve ili nista). */
    public static function moveSeriesAction(): Action
    {
        return Action::make('moveSeries')
            ->label(PracticeLang::t('practice.series.move_series'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn (Appointment $record): bool => $record->series_id !== null && $record->status === AppointmentStatus::Confirmed && (bool) $record->slot->start?->isFuture())
            ->authorize('update')
            ->modalHeading(PracticeLang::t('practice.series.move_series'))
            ->modalDescription(PracticeLang::t('practice.series.move_series_description'))
            ->modalSubmitActionLabel(PracticeLang::t('practice.series.move_series'))
            ->fillForm(fn (Appointment $record): array => [
                'location_id' => $record->location_id,
                'service_id' => $record->service_id,
                'provider_id' => $record->provider_id,
                'date' => $record->slot->start?->setTimezone(PracticeOptions::timezone())->toDateString(),
            ])
            ->schema(AppointmentBookingFields::make(withPrefill: false, lockLocation: true, lockService: true))
            ->action(function (Appointment $record, array $data): void {
                $series = AppointmentSeries::query()->find($record->series_id);
                $slot = AppointmentBookingFields::decodeSlot($data['slot'] ?? null);

                if (! $series instanceof AppointmentSeries || $slot === null) {
                    self::fail(PracticeLang::t('practice.calendar.cannot_move'));
                }

                try {
                    $moved = app(AppointmentSeriesService::class)->moveFrom($series, $record, $slot['start'], $slot['providerId'], Auth::id() !== null ? (string) Auth::id() : null);
                } catch (SlotNoLongerAvailableException) {
                    self::fail(PracticeLang::t('practice.appointment.errors.slot_taken'));
                } catch (AppointmentCannotBeRescheduledException) {
                    self::fail(PracticeLang::t('practice.calendar.cannot_move'));
                }

                Notification::make()->title(PracticeLang::t('practice.series.moved_n', ['count' => count($moved)]))->success()->send();
            });
    }

    /** Otkazuje ovaj i sve buduce termine iste serije (ponavljajuci termini). */
    public static function cancelSeriesAction(): Action
    {
        return Action::make('cancelSeries')
            ->label(PracticeLang::t('practice.series.cancel_series'))
            ->icon('heroicon-o-arrow-path')
            ->color('danger')
            ->visible(fn (Appointment $record): bool => $record->series_id !== null && in_array($record->status, [AppointmentStatus::Confirmed, AppointmentStatus::Held, AppointmentStatus::Requested], true))
            ->authorize('update')
            ->requiresConfirmation()
            ->modalHeading(PracticeLang::t('practice.series.cancel_series'))
            ->modalDescription(PracticeLang::t('practice.series.cancel_series_confirm'))
            ->action(function (Appointment $record): void {
                $series = AppointmentSeries::query()->find($record->series_id);

                if (! $series instanceof AppointmentSeries) {
                    return;
                }

                $from = $record->slot->start ?? CarbonImmutable::now();
                $n = app(AppointmentSeriesService::class)->cancelFrom($series, CarbonImmutable::instance($from), 'patient_request', Auth::id() !== null ? (string) Auth::id() : null);

                Notification::make()->title(PracticeLang::t('practice.series.cancelled_n', ['count' => $n]))->success()->send();
            });
    }

    private static function notifyWaitlist(string $title, ?WaitlistEntry $offered): void
    {
        Notification::make()
            ->title($title)
            ->body($offered !== null ? PracticeLang::t('practice.appointment.notifications.waitlist_offered') : null)
            ->success()
            ->send();
    }

    private static function relativeDay(Appointment $record): string
    {
        $start = $record->slot->start;

        if ($start === null) {
            return '';
        }

        $tz = PracticeOptions::timezone();
        $day = $start->setTimezone($tz)->startOfDay();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $diff = (int) $today->diffInDays($day, false);

        return match (true) {
            $diff === 0 => PracticeLang::t('practice.appointment.relative.today'),
            $diff === 1 => PracticeLang::t('practice.appointment.relative.tomorrow'),
            $diff === -1 => PracticeLang::t('practice.appointment.relative.yesterday'),
            default => self::weekday($day),
        };
    }

    private static function weekday(CarbonImmutable $day): string
    {
        return Calendar::weekdayLong($day);
    }

    private static function friendly(\Throwable $e): string
    {
        return match (true) {
            $e instanceof SlotNoLongerAvailableException => PracticeLang::t('practice.appointment.errors.slot_taken'),
            $e instanceof InvalidLicenseForBookingException => PracticeLang::t('practice.appointment.errors.license_invalid'),
            default => PracticeLang::t('practice.appointment.errors.invalid_state'),
        };
    }

    private static function fail(string $title, string $body = ''): never
    {
        Notification::make()->title($title)->body($body !== '' ? $body : null)->danger()->send();

        throw new Halt;
    }
}
