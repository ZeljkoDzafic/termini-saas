<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Widgets;

use App\Domain\Clinical\Patient\PatientOverview;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentInfolist;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\OrganizationPatientRecord;
use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Pregled klijenta na vrhu kartona: sljedeci i zadnji termin, istorija; dug i uplate samo uz
 * InvoicePolicy::viewAny (billing.read). Recepcija tako vidi termine, ne i finansije.
 */
class PatientOverviewWidget extends Widget
{
    protected string $view = 'filament.practice.widgets.patient-overview';

    protected int|string|array $columnSpan = 'full';

    public ?Model $record = null;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $record = $this->record;

        if (! $record instanceof OrganizationPatientRecord) {
            return ['overview' => null];
        }

        $user = Auth::user();
        $withBilling = $user instanceof User && $user->can('viewAny', Invoice::class);
        $withClinical = false;

        return [
            'overview' => app(PatientOverview::class)->for($record->patient_identity_id, $withClinical, $withBilling),
            'withBilling' => $withBilling,
            'withClinical' => $withClinical,
            'alerts' => $record->alerts_summary,
            'bookUrl' => $user instanceof User && $user->can('create', Appointment::class)
                ? AppointmentResource::getUrl('create', ['patient' => $record->patient_identity_id])
                : null,
            'when' => static fn (?Appointment $appointment): ?string => $appointment instanceof Appointment ? AppointmentInfolist::when($appointment) : null,
        ];
    }
}
