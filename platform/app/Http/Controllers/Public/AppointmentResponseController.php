<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\OnlineMeetings\MeetingLinkResolver;
use App\Domain\Scheduling\AppointmentCannotBeRescheduledException;
use App\Domain\Scheduling\PatientResponseService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Models\Appointment;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stranica iz podsjetnika: "Potvrdjujem" / "Otkazujem" (spec 002 PX-14). Sve tri rute su
 * potpisane istim potpisom (organizacija + termin + rok), bez prijave.
 */
final class AppointmentResponseController
{
    public function __construct(
        private readonly PatientResponseService $responses,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function show(string $organization, string $appointment): View
    {
        return $this->within($organization, $appointment, fn (Appointment $a, Organization $o): View => view('public.appointment-response', [
            'appointment' => $a,
            'organization' => $o,
            'canRespond' => PatientResponseService::canRespond($a),
            'canCancel' => PatientResponseService::canCancel($a),
            'rescheduleUrl' => $this->responses->rescheduleLink($a),
            'meetingUrl' => PatientResponseService::canRespond($a) ? app(MeetingLinkResolver::class)->urlFor($a) : null,
            'state' => session('response_state'),
        ]));
    }

    /**
     * Pomjeranje termina linkom iz poruke: lista slobodnih javnih slotova za isto osoblje i uslugu.
     */
    public function reschedule(string $organization, string $appointment): View
    {
        return $this->within($organization, $appointment, fn (Appointment $a, Organization $o): View => view('public.appointment-reschedule', [
            'appointment' => $a,
            'organization' => $o,
            'options' => $this->responses->rescheduleOptions($a),
            'error' => session('reschedule_error'),
        ]));
    }

    public function rescheduleStore(Request $request, string $organization, string $appointment): RedirectResponse
    {
        $slot = $request->input('slot');

        if (! is_string($slot) || preg_match('/^[0-9T:+\-.Z]{20,35}$/', $slot) !== 1) {
            return back()->with('reschedule_error', 'invalid');
        }

        try {
            $start = CarbonImmutable::parse($slot);
        } catch (\Throwable) {
            return back()->with('reschedule_error', 'invalid');
        }

        $failed = $this->within($organization, $appointment, function (Appointment $a) use ($start): bool {
            try {
                $this->responses->reschedule($a, $start);

                return false;
            } catch (AppointmentCannotBeRescheduledException|SlotNoLongerAvailableException) {
                return true;
            }
        });

        if ($failed) {
            return back()->with('reschedule_error', 'unavailable');
        }

        return redirect()->route('appointment.respond', [
            'organization' => $organization,
            'appointment' => $appointment,
        ] + $this->signedQueryFor($organization, $appointment))->with('response_state', 'rescheduled');
    }

    /**
     * Nakon pomjeranja stari potpisani link vise ne vazi (rok = stari pocetak), pa se klijent vraca
     * na stranicu sa novim potpisom.
     *
     * @return array<string, string>
     */
    private function signedQueryFor(string $organization, string $appointment): array
    {
        $url = $this->within($organization, $appointment, fn (Appointment $a): ?string => $this->responses->link($a));

        if ($url === null) {
            return [];
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $signed = [];

        foreach ($query as $key => $value) {
            $signed[(string) $key] = is_scalar($value) ? (string) $value : '';
        }

        return $signed;
    }

    public function confirm(string $organization, string $appointment): RedirectResponse
    {
        $this->within($organization, $appointment, function (Appointment $a): void {
            $this->responses->confirm($a);
        });

        return back()->with('response_state', 'confirmed');
    }

    public function cancel(string $organization, string $appointment): RedirectResponse
    {
        $this->within($organization, $appointment, function (Appointment $a): void {
            $this->responses->cancel($a);
        });

        return back()->with('response_state', 'cancelled');
    }

    /**
     * @template T
     *
     * @param  Closure(Appointment, Organization): T  $callback
     * @return T
     */
    private function within(string $organizationId, string $appointmentId, Closure $callback): mixed
    {
        $organization = Organization::query()->whereKey($organizationId)->firstOrFail();

        return DB::transaction(function () use ($organization, $appointmentId, $callback): mixed {
            $this->variable->set($organization->id);

            return $this->tenant->runFor($organization->id, function () use ($organization, $appointmentId, $callback): mixed {
                $appointment = Appointment::query()->with('location')->whereKey($appointmentId)->firstOrFail();

                return $callback($appointment, $organization);
            });
        });
    }
}
