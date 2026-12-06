<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Filament\Practice\Support\AppointmentStatusPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * Dnevni raspored za stampu: rezerva na papiru kad nestane interneta ili struje. Jedna lokacija,
 * jedan dan, termini po vremenu sa kontaktom pacijenta (da se zna kome se javiti). Bez dijagnoza
 * i bez kliničkog sadrzaja. Nije u meniju; otvara se iz kalendara.
 */
class PrintSchedule extends Page
{
    protected string $view = 'filament.practice.pages.print-schedule';

    protected static ?string $slug = 'raspored-za-stampu';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?string $date = null;

    #[Url]
    public ?string $location = null;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Appointment::class);
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.print_schedule.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $location = $this->location !== null ? Location::query()->find($this->location) : null;
        $location ??= Location::query()->orderBy('name')->first();
        $tz = $location instanceof Location ? $location->timezone : PracticeOptions::timezone();
        $day = $this->date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) === 1
            ? CarbonImmutable::parse($this->date, $tz)->startOfDay()
            : CarbonImmutable::now($tz)->startOfDay();

        $rows = [];

        if ($location instanceof Location) {
            $appointments = Appointment::query()
                ->with(['patientIdentity', 'service', 'provider'])
                ->where('location_id', $location->id)
                ->whereIn('status', AppointmentStatusPresenter::occupyingValues())
                ->whereRaw('slot && tstzrange(?, ?)', [$day->utc(), $day->addDay()->utc()])
                ->orderByRaw('lower(slot)')
                ->get();

            foreach ($appointments as $appointment) {
                $start = $appointment->slot->start?->setTimezone($tz);
                $end = $appointment->slot->end?->setTimezone($tz);
                $rows[] = [
                    'time' => ($start?->format('H:i') ?? '—').' – '.($end?->format('H:i') ?? '—'),
                    'patient' => PracticeOptions::patientLabel($appointment->patientIdentity),
                    'contact' => EncryptedBinary::decrypt($appointment->patientIdentity?->contact_enc) ?? '',
                    'service' => $appointment->service->name ?? '—',
                    'provider' => $appointment->provider->display_name ?? PracticeLang::t('practice.calendar.unassigned'),
                    'status' => AppointmentStatusPresenter::label($appointment->status),
                ];
            }
        }

        return [
            'rows' => $rows,
            'locationName' => $location instanceof Location ? $location->name : '—',
            'dayLabel' => $day->translatedFormat('l, d.m.Y.'),
            'printedAt' => CarbonImmutable::now($tz)->format('d.m.Y. H:i'),
        ];
    }
}
