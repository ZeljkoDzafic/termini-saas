<?php

declare(strict_types=1);

namespace App\Filament\Practice\Widgets;

use App\Enums\AppointmentStatus;
use App\Filament\Practice\Pages\Calendar;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Resources\Appointments\Tables\AppointmentsTable;
use App\Filament\Practice\Support\AppointmentStatusPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Spec 002 UX-03: danasnji raspored sa akcijama prijema. Akcije su iste instance kao u listi
 * termina (AppointmentsTable::workflowActions), pa logika postoji na jednom mjestu.
 */
class TodayScheduleWidget extends TableWidget
{
    use ChecksAppointmentAccess;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $today = CarbonImmutable::now(PracticeOptions::timezone())->startOfDay();

        return $table
            ->heading(PracticeLang::t('practice.dashboard.schedule_heading'))
            ->query(fn () => Appointment::query()
                ->with(['patientIdentity', 'provider', 'service', 'location'])
                ->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$today->utc(), $today->addDay()->utc()])
                ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::Requested->value])
                ->orderByRaw('lower(slot) asc'))
            ->columns([
                TextColumn::make('time')
                    ->label(PracticeLang::t('practice.appointment.fields.when'))
                    ->getStateUsing(fn (Appointment $record): string => self::time($record))
                    ->weight('medium'),
                TextColumn::make('patient')
                    ->label(PracticeLang::t('practice.appointment.fields.patient'))
                    ->getStateUsing(fn (Appointment $record): string => PracticeOptions::patientLabel($record->patientIdentity)),
                TextColumn::make('service.name')
                    ->label(PracticeLang::t('practice.appointment.fields.service'))
                    ->placeholder('—'),
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.appointment.fields.provider'))
                    ->placeholder(PracticeLang::t('practice.common.unassigned')),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.appointment.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (AppointmentStatus $state): string => AppointmentStatusPresenter::label($state))
                    ->color(fn (AppointmentStatus $state): string => AppointmentStatusPresenter::color($state)),
            ])
            ->recordUrl(fn (Appointment $record): string => AppointmentResource::getUrl('view', ['record' => $record]))
            ->recordActions(AppointmentsTable::workflowActions())
            ->headerActions([
                Action::make('calendar')
                    ->label(PracticeLang::t('practice.appointment.actions.calendar'))
                    ->icon('heroicon-o-calendar')
                    ->color('gray')
                    ->url(Calendar::getUrl()),
            ])
            ->emptyStateHeading(PracticeLang::t('practice.dashboard.schedule_empty'))
            ->emptyStateIcon('heroicon-o-sun')
            ->paginated(false)
            ->poll('60s');
    }

    private static function time(Appointment $record): string
    {
        $tz = $record->location->timezone ?? PracticeOptions::timezone();
        $start = $record->slot->start?->setTimezone($tz);
        $end = $record->slot->end?->setTimezone($tz);

        return $start === null ? '—' : $start->format('H:i').($end !== null ? ' – '.$end->format('H:i') : '');
    }
}
