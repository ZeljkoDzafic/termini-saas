<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Scheduling\RecallInviteService;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Appointment;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Pozivi na kontrolu (spec 002 PX-20). Pristup: isto kao termini (AppointmentPolicy::viewAny);
 * slanje trazi pravo izmjene zadnjeg termina pacijenta (AppointmentPolicy::update).
 */
class Recall extends Page
{
    /** @var list<int> */
    public const array MONTH_OPTIONS = [6, 9, 12, 18, 24];

    protected string $view = 'filament.practice.pages.recall';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'pozivi-na-kontrolu';

    #[Url]
    public int $months = 6;

    /** @var list<string> */
    public array $selected = [];

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.recall.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.recall.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Appointment::class);
    }

    public function mount(): void
    {
        if (! in_array($this->months, self::MONTH_OPTIONS, true)) {
            $this->months = 6;
        }
    }

    public function updatedMonths(): void
    {
        $this->selected = [];
    }

    public function invite(string $lastAppointmentId): void
    {
        $this->send([$lastAppointmentId]);
    }

    public function inviteSelected(): void
    {
        $this->send($this->selected);
        $this->selected = [];
    }

    /**
     * @param  list<string>  $appointmentIds
     */
    private function send(array $appointmentIds): void
    {
        $service = app(RecallInviteService::class);
        $sent = 0;
        $skipped = 0;

        foreach ($appointmentIds as $id) {
            $appointment = Appointment::query()->find($id);

            if (! $appointment instanceof Appointment || Gate::denies('update', $appointment)) {
                $skipped++;

                continue;
            }

            $service->invite($id) ? $sent++ : $skipped++;
        }

        Notification::make()
            ->title(PracticeLang::t('practice.recall.sent', ['count' => $sent]))
            ->body($skipped > 0 ? PracticeLang::t('practice.recall.skipped', ['count' => $skipped]) : null)
            ->color($sent > 0 ? 'success' : 'warning')
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'rows' => app(RecallInviteService::class)->due($this->months),
            'options' => self::MONTH_OPTIONS,
        ];
    }
}
