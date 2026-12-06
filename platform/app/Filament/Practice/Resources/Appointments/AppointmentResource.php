<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments;

use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Practice\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Practice\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentForm;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentInfolist;
use App\Filament\Practice\Resources\Appointments\Tables\AppointmentsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Appointment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Termini ordinacije (db/schema.sql sekcija 06, FR-005/FR-006).
 *
 * Nema Edit stranice: slot se ne mijenja slobodnim uredjivanjem jer bi to zaobislo rezervaciju
 * resursa u BookingService (Ustav §5). Sve promjene statusa idu kroz akcije u
 * Tables\AppointmentsTable, koje pozivaju domenske servise. Autorizacija: AppointmentPolicy
 * (Permission::AppointmentManage + Purpose::Scheduling) + RLS.
 */
class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.appointment.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.appointment.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.appointment.plural');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Appointment::query()->where('status', AppointmentStatus::Requested->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return PracticeLang::t('practice.appointment.badge_tooltip');
    }

    public static function form(Schema $schema): Schema
    {
        return AppointmentForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AppointmentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AppointmentsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAppointments::route('/'),
            'create' => CreateAppointment::route('/create'),
            'view' => ViewAppointment::route('/{record}'),
        ];
    }
}
