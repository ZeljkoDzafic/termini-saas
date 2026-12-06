<?php

declare(strict_types=1);

namespace App\Filament\Practice\Widgets;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Widgeti dashboarda prikazuju termine, pa ih vidi samo ko smije vidjeti listu termina
 * (AppointmentPolicy::viewAny) — spec 002 UX-03.
 */
trait ChecksAppointmentAccess
{
    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Appointment::class);
    }
}
