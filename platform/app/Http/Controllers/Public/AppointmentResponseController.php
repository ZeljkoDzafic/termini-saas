<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Scheduling\PatientResponseService;
use App\Models\Appointment;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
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
            'state' => session('response_state'),
        ]));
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
