<?php

declare(strict_types=1);

namespace App\Filament\Practice\Widgets;

use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Spec 002 UX-03: kljucne brojke dana. Sve brojke idu kroz tenant-scoped Appointment (global
 * scope + RLS), pa se nikad ne mijesaju ordinacije.
 */
class PracticeStatsOverview extends StatsOverviewWidget
{
    use ChecksAppointmentAccess;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected function getHeading(): ?string
    {
        return PracticeLang::t('practice.dashboard.heading');
    }

    protected function getStats(): array
    {
        $tz = PracticeOptions::timezone();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $tomorrow = $today->addDay();

        $active = [
            AppointmentStatus::Confirmed->value,
            AppointmentStatus::CheckedIn->value,
            AppointmentStatus::InProgress->value,
            AppointmentStatus::Completed->value,
        ];

        $todayCount = $this->between($today, $tomorrow)->whereIn('status', $active)->count();
        $waiting = $this->between($today, $tomorrow)->whereIn('status', [AppointmentStatus::Confirmed->value])->count();
        $inPractice = $this->between($today, $tomorrow)->whereIn('status', [AppointmentStatus::CheckedIn->value, AppointmentStatus::InProgress->value])->count();
        $done = $this->between($today, $tomorrow)->where('status', AppointmentStatus::Completed->value)->count();
        $requests = Appointment::query()->where('status', AppointmentStatus::Requested->value)->count();

        $monthAgo = $today->subDays(30);
        $attended = $this->between($monthAgo, $today)->whereIn('status', [AppointmentStatus::Completed->value, AppointmentStatus::NoShow->value])->count();
        $noShows = $this->between($monthAgo, $today)->where('status', AppointmentStatus::NoShow->value)->count();
        $noShowRate = $attended > 0 ? round($noShows / $attended * 100, 1) : 0.0;

        return [
            Stat::make(PracticeLang::t('practice.dashboard.today'), (string) $todayCount)
                ->description(PracticeLang::t('practice.dashboard.today_detail', ['waiting' => $waiting, 'in_practice' => $inPractice, 'done' => $done]))
                ->descriptionIcon('heroicon-m-calendar-days')
                ->chart($this->lastSevenDays($today, $active))
                ->color('primary')
                ->url(AppointmentResource::getUrl('index')),
            Stat::make(PracticeLang::t('practice.dashboard.requests'), (string) $requests)
                ->description(PracticeLang::t($requests > 0 ? 'practice.dashboard.requests_action' : 'practice.dashboard.requests_none'))
                ->descriptionIcon($requests > 0 ? 'heroicon-m-inbox-arrow-down' : 'heroicon-m-check')
                ->color($requests > 0 ? 'warning' : 'success')
                ->url(AppointmentResource::getUrl('index', ['activeTab' => 'requests'])),
            Stat::make(PracticeLang::t('practice.dashboard.completed_today'), (string) $done)
                ->description(PracticeLang::t('practice.dashboard.completed_detail', ['total' => $todayCount]))
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('success'),
            Stat::make(PracticeLang::t('practice.dashboard.no_show_rate'), $noShowRate.' %')
                ->description(PracticeLang::t('practice.dashboard.no_show_detail', ['count' => $noShows]))
                ->descriptionIcon('heroicon-m-user-minus')
                ->color($noShowRate >= 10 ? 'danger' : 'gray'),
        ];
    }

    /**
     * @return Builder<Appointment>
     */
    private function between(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Appointment::query()->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$from->utc(), $to->utc()]);
    }

    /**
     * @param  list<string>  $statuses
     * @return list<float>
     */
    private function lastSevenDays(CarbonImmutable $today, array $statuses): array
    {
        $series = [];

        for ($i = 6; $i >= 0; $i--) {
            $day = $today->subDays($i);
            $series[] = (float) $this->between($day, $day->addDay())->whereIn('status', $statuses)->count();
        }

        return $series;
    }
}
