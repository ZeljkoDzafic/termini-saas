<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Identity\OwnerAsDentistService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\InvalidAppointmentTransitionException;
use App\Domain\Scheduling\WaitingRoomBoard;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Cekaonica uzivo (spec 002 PX-15): danasnji pacijenti lokacije po fazama, sa prelazima kroz
 * AppointmentLifecycleService (audit). Osvjezava se sama (wire:poll), pa recepcija i stomatolog
 * vide isto stanje bez osvjezavanja stranice.
 */
class WaitingRoom extends Page
{
    protected string $view = 'filament.practice.pages.waiting-room';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'cekaonica';

    #[Url]
    public ?string $location = null;

    /** "Samo moji" za vlasnika/stomatologa koji radi kao stomatolog. */
    #[Url]
    public bool $mine = false;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.waiting_room.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.waiting_room.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Appointment::class);
    }

    public function mount(): void
    {
        $locations = PracticeOptions::locations();

        if ($this->location === null || ! array_key_exists($this->location, $locations)) {
            $this->location = array_key_first($locations);
        }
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
                default => throw InvalidAppointmentTransitionException::between($appointment->id, $appointment->status, $appointment->status),
            };
        } catch (InvalidAppointmentTransitionException) {
            Notification::make()->title(PracticeLang::t('practice.appointment.notifications.status_unchanged'))->danger()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tvScreen')
                ->label(PracticeLang::t('practice.waiting_room.tv_screen'))
                ->icon('heroicon-o-tv')
                ->color('gray')
                ->modalDescription(PracticeLang::t('practice.waiting_room.tv_hint'))
                ->modalSubmitAction(false)
                ->modalContent(fn () => view('filament.practice.pages.waiting-room-tv-link', ['url' => $this->tvUrl()])),
        ];
    }

    /**
     * Lokacija iz `$location` SAMO ako pripada trenutnoj ordinaciji. Livewire svojstvo je javno i
     * klijent ga moze promijeniti nakon mount(), pa se provjera ponavlja pri svakoj upotrebi;
     * inace bi se potpisao TV link za tudju lokaciju (nalaz Codex review-a na PR #8).
     */
    private function ownLocation(): ?Location
    {
        if ($this->location === null || ! array_key_exists($this->location, PracticeOptions::locations())) {
            return null;
        }

        $location = Location::query()->find($this->location);

        return $location instanceof Location ? $location : null;
    }

    public function tvUrl(): ?string
    {
        $location = $this->ownLocation();

        if (! $location instanceof Location) {
            return null;
        }

        // Potpisan link bez prijave: TV u cekaonici nema korisnika. Ekran prikazuje samo inicijale.
        return app(UrlGenerator::class)->temporarySignedRoute('waiting-room.screen', now()->addYear(), ['location' => $location->id]);
    }

    private function myProviderId(): ?string
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null ? OwnerAsDentistService::providerFor($user, $org)?->id : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $location = $this->ownLocation();

        return [
            'board' => $location instanceof Location ? app(WaitingRoomBoard::class)->for($location, withNames: true, providerId: $this->mine ? $this->myProviderId() : null) : null,
            'myProviderId' => $this->myProviderId(),
            'locations' => PracticeOptions::locations(),
        ];
    }
}
