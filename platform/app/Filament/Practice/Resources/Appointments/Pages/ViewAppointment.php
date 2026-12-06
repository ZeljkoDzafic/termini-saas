<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments\Pages;

use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Resources\Appointments\Tables\AppointmentsTable;
use Filament\Resources\Pages\ViewRecord;

class ViewAppointment extends ViewRecord
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...AppointmentsTable::workflowActions(),
            ...AppointmentsTable::secondaryActions(),
        ];
    }
}
