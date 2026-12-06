<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Domain\Scheduling\PatientPortalAppointments;
use App\Models\PatientIdentity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Spec 002 PX-07: termin kao .ics za kalendar telefona. Samo vlasnik termina (prijavljen
 * pacijent); tudji ili nepostojeci termin daje isti 404.
 */
final class AppointmentCalendarController
{
    public function __invoke(Request $request, string $appointment, PatientPortalAppointments $appointments): Response
    {
        $user = $request->user();
        $patient = $user instanceof User ? PatientIdentity::query()->where('user_id', $user->id)->first() : null;
        $found = $patient instanceof PatientIdentity ? $appointments->find($patient, $appointment) : null;

        if ($found === null || $found->slot->start === null) {
            throw new NotFoundHttpException;
        }

        return response($appointments->ics($found), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="termin.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
