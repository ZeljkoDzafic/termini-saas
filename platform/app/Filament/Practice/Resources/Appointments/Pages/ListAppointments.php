<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments\Pages;

use App\Enums\AppointmentStatus;
use App\Filament\Practice\Pages\Calendar;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListAppointments extends ListRecords
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('calendar')
                ->label(PracticeLang::t('practice.appointment.actions.calendar'))
                ->icon('heroicon-o-calendar')
                ->color('gray')
                ->url(Calendar::getUrl()),
            CreateAction::make()->label(PracticeLang::t('practice.appointment.actions.create'))->icon('heroicon-o-plus'),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        [$todayStart, $tomorrowStart] = self::todayBounds();
        $requested = Appointment::query()->where('status', AppointmentStatus::Requested->value)->count();

        return [
            'today' => Tab::make(PracticeLang::t('practice.appointment.tabs.today'))
                ->icon('heroicon-o-sun')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$todayStart, $tomorrowStart])),
            'requests' => Tab::make(PracticeLang::t('practice.appointment.tabs.requests'))
                ->icon('heroicon-o-inbox-arrow-down')
                ->badge($requested > 0 ? $requested : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', AppointmentStatus::Requested->value)),
            'upcoming' => Tab::make(PracticeLang::t('practice.appointment.tabs.upcoming'))
                ->icon('heroicon-o-arrow-trending-up')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->whereRaw('lower(slot) >= ?', [$tomorrowStart])
                    ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])),
            'past' => Tab::make(PracticeLang::t('practice.appointment.tabs.past'))
                ->icon('heroicon-o-clock')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->whereRaw('lower(slot) < ?', [$todayStart])
                    ->reorder()
                    ->orderByRaw('lower(slot) desc')),
            'all' => Tab::make(PracticeLang::t('practice.appointment.tabs.all')),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'today';
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function todayBounds(): array
    {
        $today = CarbonImmutable::now(PracticeOptions::timezone())->startOfDay();

        return [$today->utc(), $today->addDay()->utc()];
    }
}
