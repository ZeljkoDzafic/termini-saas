<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Tables\TableAvailability;
use App\Domain\Tables\TableConfig;
use App\Domain\Tables\TableNotAvailableException;
use App\Domain\Tables\TableReservationLinks;
use App\Domain\Tables\TableReservationService;
use App\Domain\Tables\TableRuleException;
use App\Enums\AppointmentStatus;
use App\Enums\DepositStatus;
use App\Models\Appointment;
use App\Models\AppointmentDeposit;
use App\Models\Location;
use App\Models\Organization;
use App\Models\TableReservation;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Stranica gosta uz rezervaciju stola (spec 006): pregled, izmjena (vrijeme, broj gostiju) i otkaz potpisanim linkom bez prijave. Potpis nosi
 * ordinaciju i rezervaciju i vazi do kraja boravka; stranica ne prikazuje ime, napomenu ni sto. Otkaz poslije roka lokacije
 * (`patient_cancel_notice_hours`) je dozvoljen, ali gost je upozoren da se uplacen depozit ne vraca (no-show politika lokacije).
 */
final class TableReservationController
{
    public function __construct(
        private readonly TableReservationService $reservations,
        private readonly TableAvailability $availability,
    ) {}

    public function show(Request $request, string $organization, string $appointment): View
    {
        return $this->within($organization, $appointment, function (Appointment $a, Location $location, TableReservation $r) use ($request, $organization): View {
            $start = $a->slot->start;
            $end = $a->slot->end;
            $params = ['organization' => $organization, 'appointment' => $a->id];
            $options = [];
            $date = $request->query('datum');
            $party = $request->query('osoba');
            $canChange = $this->canChange($a, $location);

            if ($canChange && is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
                $count = is_string($party) && ctype_digit($party) ? (int) $party : $r->party_size;

                foreach ($this->availability->slots($location, $date, $count, null, true, $a->id) as $slot) {
                    $options[] = ['key' => $slot->start->toIso8601String(), 'label' => $slot->start->setTimezone($location->timezone)->format('H:i')];
                }
            }

            $deposit = AppointmentDeposit::query()->where('appointment_id', $a->id)->whereNull('attendee_id')->first();
            $keepsDeposit = $deposit instanceof AppointmentDeposit && $deposit->status === DepositStatus::Paid && $start !== null && $start->subHours($location->patient_cancel_notice_hours)->isPast();

            return view('public.table-reservation', [
                'organization' => Organization::query()->whereKey($organization)->firstOrFail(),
                'location' => $location,
                'appointment' => $a,
                'reservation' => $r,
                'start' => $start?->setTimezone($location->timezone),
                'party' => $r->party_size,
                'active' => in_array($a->status, [AppointmentStatus::Confirmed, AppointmentStatus::Requested, AppointmentStatus::Held], true) && $end !== null && $end->isFuture(),
                'canCancel' => $this->canCancel($a, $location),
                'canChange' => $canChange,
                'keepsDeposit' => $keepsDeposit,
                'cancelUrl' => $end !== null ? URL::temporarySignedRoute('table.reservation.cancel', $end, $params) : null,
                'updateUrl' => $end !== null ? URL::temporarySignedRoute('table.reservation.update', $end, $params) : null,
                'options' => $options,
                'date' => is_string($date) ? $date : null,
                'maxParty' => TableConfig::settings($location)->max_party_size,
                'state' => session('table_state'),
                'bookUrl' => TableReservationLinks::bookUrl($location),
            ]);
        });
    }

    public function cancel(string $organization, string $appointment): RedirectResponse
    {
        $this->within($organization, $appointment, function (Appointment $a, Location $location): void {
            if ($this->canCancel($a, $location)) {
                $this->reservations->cancel($a, 'patient_request');
            }
        });

        return back()->with('table_state', 'cancelled');
    }

    public function update(Request $request, string $organization, string $appointment): RedirectResponse
    {
        $slot = $request->input('slot');
        $party = $request->input('party');

        if (! is_string($slot) || preg_match('/^[0-9T:+\-.Z]{20,35}$/', $slot) !== 1 || ! is_string($party) || ! ctype_digit($party)) {
            return back()->with('table_state', 'invalid');
        }

        try {
            $start = CarbonImmutable::parse($slot)->utc();
        } catch (\Throwable) {
            return back()->with('table_state', 'invalid');
        }

        $failed = $this->within($organization, $appointment, function (Appointment $a, Location $location) use ($start, $party): bool {
            if (! $this->canChange($a, $location)) {
                return true;
            }

            try {
                $this->reservations->reschedule($a, $start, (int) $party, public: true);

                return false;
            } catch (TableNotAvailableException|TableRuleException) {
                return true;
            }
        });

        if ($failed) {
            return back()->with('table_state', 'unavailable');
        }

        // Potpis starog linka vazi do starog kraja boravka: gost se vraca na stranicu sa novim potpisom.
        $url = $this->within($organization, $appointment, fn (Appointment $a): ?string => TableReservationLinks::manageUrl($a->refresh()));

        return ($url !== null ? redirect()->to($url) : back())->with('table_state', 'changed');
    }

    private function canCancel(Appointment $a, Location $location): bool
    {
        $end = $a->slot->end;

        return $location->patient_self_cancel
            && in_array($a->status, [AppointmentStatus::Confirmed, AppointmentStatus::Requested, AppointmentStatus::Held], true)
            && $end !== null && $end->isFuture();
    }

    private function canChange(Appointment $a, Location $location): bool
    {
        $start = $a->slot->start;

        return $location->patient_self_reschedule
            && in_array($a->status, [AppointmentStatus::Confirmed, AppointmentStatus::Requested], true)
            && $a->reschedule_count < $location->patient_max_reschedules
            && $start !== null
            && CarbonImmutable::instance($start)->subHours($location->patient_reschedule_notice_hours)->isFuture();
    }

    /**
     * @template T
     *
     * @param  \Closure(Appointment, Location, TableReservation): T  $callback
     * @return T
     */
    private function within(string $organization, string $appointment, \Closure $callback): mixed
    {
        return RunsInTenant::run($organization, function () use ($appointment, $callback): mixed {
            $a = Appointment::query()->whereKey($appointment)->whereHas('tableReservation')->first();

            if (! $a instanceof Appointment) {
                abort(404);
            }

            $location = Location::query()->whereKey($a->location_id)->firstOrFail();
            $reservation = TableReservation::query()->whereKey($a->id)->firstOrFail();

            return $callback($a, $location, $reservation);
        });
    }
}
