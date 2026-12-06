<?php

declare(strict_types=1);

namespace App\Filament\Practice\Widgets;

use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentInfolist;
use App\Filament\Practice\Resources\Appointments\Tables\AppointmentsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Spec 002 UX-03: zahtjevi za termin koji cekaju recepciju. Vidljiv samo kad ih ima.
 */
class PendingRequestsWidget extends TableWidget
{
    use ChecksAppointmentAccess {
        canView as canViewAppointments;
    }

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return self::canViewAppointments()
            && Appointment::query()->where('status', AppointmentStatus::Requested->value)->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(PracticeLang::t('practice.dashboard.requests_heading'))
            ->query(fn () => Appointment::query()
                ->with(['patientIdentity', 'service', 'location'])
                ->where('status', AppointmentStatus::Requested->value)
                ->orderByRaw('lower(slot) asc'))
            ->columns([
                TextColumn::make('when')
                    ->label(PracticeLang::t('practice.dashboard.requested_time'))
                    ->getStateUsing(fn (Appointment $record): string => AppointmentInfolist::when($record)),
                TextColumn::make('patient')
                    ->label(PracticeLang::t('practice.appointment.fields.patient'))
                    ->getStateUsing(fn (Appointment $record): string => PracticeOptions::patientLabel($record->patientIdentity)),
                TextColumn::make('service.name')
                    ->label(PracticeLang::t('practice.appointment.fields.service'))
                    ->placeholder('—'),
                TextColumn::make('source')
                    ->label(PracticeLang::t('practice.appointment.fields.source'))
                    ->formatStateUsing(fn (string $state): string => AppointmentInfolist::sourceLabel($state)),
            ])
            ->recordActions([
                AppointmentsTable::confirmRequestAction(),
                AppointmentsTable::rejectAction(),
            ])
            ->paginated([5, 10]);
    }
}
